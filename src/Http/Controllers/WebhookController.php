<?php

declare(strict_types=1);

namespace Onelegdev\Index\Http\Controllers;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Onelegdev\Index\Delivery\PullDocs;
use Onelegdev\Index\Delivery\Puller;
use Onelegdev\Index\Delivery\Signature;
use Onelegdev\Index\Index;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Sources\Bundle;
use Onelegdev\Index\Sources\BundleStore;

/**
 * Receives docs from elsewhere, so changes go live without a deploy:
 *
 * - `X-Index-Event: bundle` stores a bundle uploaded by `index:publish`;
 * - `X-Index-Event: clear` clears a version's caches after `index:publish --disk`;
 * - `X-Index-Event: pull` and GitHub's push event queue `index:pull`.
 *
 * Every request must be signed with the webhook secret.
 */
final class WebhookController
{
    public function __construct(
        private readonly Index $index,
        private readonly BundleStore $store,
        private readonly Dispatcher $bus,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $secret = config('index.webhook.secret');
        abort_unless(is_string($secret) && $secret !== '', 404);

        $body = $request->getContent();
        $github = $request->headers->get('X-GitHub-Event');

        $signed = $github !== null
            ? Signature::verifyGitHub((string) $request->headers->get(Signature::GITHUB_HEADER), $body, $secret)
            : Signature::verify((string) $request->headers->get(Signature::HEADER), $body, $secret);

        if (! $signed) {
            return $this->answer(401, 'The request is not signed with the webhook secret, or the signature has expired.');
        }

        try {
            return match ($github ?? $request->headers->get('X-Index-Event')) {
                'bundle' => $this->bundle($body),
                'clear' => $this->clear($this->json($body)),
                'pull' => $this->pull($this->json($body)),
                'push' => $this->push($this->json($body, $request)),
                'ping' => $this->answer(200, 'Index is listening.'),
                default => $this->answer($github !== null ? 202 : 422, 'Index ignores this event.'),
            };
        } catch (InvalidArgumentException $e) {
            return $this->answer(422, $e->getMessage());
        }
    }

    private function bundle(string $body): JsonResponse
    {
        $bundle = Bundle::decode($body);
        $project = $this->project($bundle->project);

        if ($project->driver !== 'disk') {
            throw new InvalidArgumentException("Index project [{$project->handle}] doesn't take bundles: set its source driver to disk.");
        }

        $this->store->put($bundle);
        $this->index->forget($project, $bundle->version);

        return $this->answer(200, "Stored {$project->title} {$bundle->version}.", [
            'project' => $project->handle,
            'version' => $bundle->version,
            'revision' => $bundle->revision,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function clear(array $data): JsonResponse
    {
        $project = $this->project($data['project'] ?? null);
        $version = is_string($data['version'] ?? null) ? $data['version'] : null;

        $this->index->forget($project, $version);

        return $this->answer(200, 'Cleared the caches of '.$project->title.($version === null ? '' : ' '.$version).'.');
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function pull(array $data): JsonResponse
    {
        $project = $this->project($data['project'] ?? null);
        $ref = is_string($data['ref'] ?? null) ? $data['ref'] : null;

        Puller::refs($project);
        $this->bus->dispatch(new PullDocs($project->handle, $ref));

        return $this->answer(202, "Queued a pull of {$project->title}.");
    }

    /**
     * GitHub's push event: queues a pull of every git project with a
     * version on the pushed branch or tag of that repository.
     *
     * @param  array<array-key, mixed>  $data
     */
    private function push(array $data): JsonResponse
    {
        $repository = is_array($data['repository'] ?? null) ? $data['repository'] : [];
        $urls = array_filter([$repository['clone_url'] ?? null, $repository['ssh_url'] ?? null, $repository['html_url'] ?? null], is_string(...));
        $ref = is_string($data['ref'] ?? null) ? (string) preg_replace('#^refs/(heads|tags)/#', '', $data['ref']) : null;
        $queued = [];

        foreach ($this->index->projects() as $project) {
            if ($project->driver !== 'git' || $ref === null || ! self::sameRepository((string) $project->repository, $urls)) {
                continue;
            }

            try {
                $refs = Puller::refs($project);
            } catch (InvalidArgumentException) {
                continue;
            }

            if (in_array($ref, $refs, true)) {
                $this->bus->dispatch(new PullDocs($project->handle, $ref));
                $queued[] = $project->handle;
            }
        }

        return $this->answer(202, $queued === [] ? 'No version is on that ref.' : 'Queued a pull of '.implode(', ', $queued).'.', ['projects' => $queued]);
    }

    /**
     * @param  list<string>|array<array-key, string>  $urls
     */
    private static function sameRepository(string $configured, array $urls): bool
    {
        $normalize = fn (string $url): string => strtolower((string) preg_replace(
            ['#^[a-z][a-z0-9+.-]*://#i', '#^[^/@]+@#', '#^([^/:]+):(?!\d)#', '#\.git$#', '#/+$#'],
            ['', '', '$1/', '', ''],
            trim($url),
        ));

        $configured = $normalize($configured);

        foreach ($urls as $url) {
            if ($normalize($url) === $configured) {
                return true;
            }
        }

        return false;
    }

    private function project(mixed $handle): Project
    {
        if (! is_string($handle) || ! isset($this->index->projects()[$handle])) {
            throw new InvalidArgumentException('Index has no project ['.(is_string($handle) ? $handle : '').'].');
        }

        return $this->index->project($handle);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(string $body, ?Request $request = null): array
    {
        $data = json_decode($body, true);

        // GitHub can also send its payload form-encoded.
        if (! is_array($data) && $request !== null && is_string($request->input('payload'))) {
            $data = json_decode($request->input('payload'), true);
        }

        if (! is_array($data)) {
            throw new InvalidArgumentException('The request body must be JSON.');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function answer(int $status, string $message, array $data = []): JsonResponse
    {
        return new JsonResponse(['message' => $message, ...$data], $status);
    }
}
