<?php

declare(strict_types=1);

namespace Onelegdev\Index\Http\Controllers;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Onelegdev\Index\Delivery\PullDocs;
use Onelegdev\Index\Delivery\Puller;
use Onelegdev\Index\Delivery\Signature;
use Onelegdev\Index\Http\RateLimits;
use Onelegdev\Index\Index;
use Onelegdev\Index\Projects\Project;
use Onelegdev\Index\Sources\Bundle;
use Onelegdev\Index\Sources\BundleStore;
use Onelegdev\Index\Sources\BundleTooLargeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Receives docs from elsewhere, so changes go live without a deploy:
 *
 * - `X-Index-Event: bundle` stores a bundle uploaded by `index:publish`;
 * - `X-Index-Event: clear` clears a version's caches after `index:publish --disk`;
 * - `X-Index-Event: pull` and GitHub's push event queue `index:pull`.
 *
 * Every request must be signed: with a project's own secret
 * (`source.secret`) for that project, or with the global secret
 * (`index.webhook.secret`) for every project that has none. A leaked
 * secret then reaches only the projects it signs for. Each Index
 * signature is accepted once, so a captured request can't be replayed.
 */
final class WebhookController
{
    public function __construct(
        private readonly Dispatcher $bus,
        private readonly RateLimits $limits,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $global = config('index.webhook.secret');
        $global = is_string($global) && $global !== '' ? $global : null;
        $projects = $this->index()->projects();
        $own = array_filter(array_map(fn (Project $project): ?string => $project->secret, $projects), is_string(...));

        abort_if($global === null && $own === [], 404);

        // Only refused requests count, so a CI that signs what it sends is
        // never slowed down, while a sender guessing at signatures, or
        // sending large bodies to be hashed against every secret, is.
        if (($wait = $this->limits->availableIn(RateLimits::WEBHOOK, $request)) !== null) {
            return $this->answer(429, 'Too many refused requests. Try again later.')
                ->header('Retry-After', (string) $wait);
        }

        // Checked before the signature, so an oversized body is refused
        // without hashing it. Unpacking a bundle has the same limit.
        $max = $this->bundles()->maxSize();

        if ((int) $request->headers->get('Content-Length', '0') > $max) {
            return $this->refuse($request, 413, BundleTooLargeException::of($max)->getMessage());
        }

        $body = $request->getContent();

        if (strlen($body) > $max) {
            return $this->refuse($request, 413, BundleTooLargeException::of($max)->getMessage());
        }
        $github = $request->headers->get('X-GitHub-Event');

        $signed = fn (string $secret): bool => $github !== null
            ? Signature::verifyGitHub((string) $request->headers->get(Signature::GITHUB_HEADER), $body, $secret)
            : Signature::verify((string) $request->headers->get(Signature::HEADER), $body, $secret);

        $globalSigned = $global !== null && $signed($global);

        // The handles of the projects this request may act on.
        $allowed = array_keys(array_filter($projects, fn (Project $project): bool => $project->secret === null
            ? $globalSigned
            : $signed($project->secret)));

        if (! $globalSigned && $allowed === []) {
            return $this->refuse($request, 401, 'The request is not signed with a webhook secret, or the signature has expired.');
        }

        // Index's signatures carry a timestamp, so each one is taken once
        // while it is fresh: a captured upload can't be sent again to roll a
        // version back. GitHub signs only the body, and its delivery id isn't
        // signed, so its pushes aren't deduplicated; replaying one only
        // queues a pull, which skips refs whose commit is already stored.
        $replayKey = $github === null ? $this->claim((string) $request->headers->get(Signature::HEADER)) : null;

        if ($replayKey === false) {
            return $this->answer(409, 'This signed request has already been received. Sign each request anew.');
        }

        $response = null;

        try {
            return $response = $this->handle($request, $body, $github, $allowed);
        } finally {
            // A request that failed on the server may be sent again as it was.
            if (is_string($replayKey) && ($response === null || $response->getStatusCode() >= 500)) {
                $this->index()->store()->forget($replayKey);
            }
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function handle(Request $request, string $body, ?string $github, array $allowed): JsonResponse
    {
        try {
            // Each signature reaches only its own events. GitHub's carries no
            // timestamp and is never deduplicated, so a bundle, clear or pull
            // signed that way could be captured and sent again for ever.
            if ($github !== null) {
                return match ($github) {
                    'push' => $this->push($this->json($body, $request), $allowed),
                    'ping' => $this->answer(200, 'Index is listening.'),
                    default => $this->answer(202, 'Index ignores this event.'),
                };
            }

            return match ($request->headers->get('X-Index-Event')) {
                'bundle' => $this->bundle($body, $allowed),
                'clear' => $this->clear($this->json($body), $allowed),
                'pull' => $this->pull($this->json($body), $allowed),
                default => $this->answer(422, 'Index ignores this event.'),
            };
        } catch (BundleTooLargeException $e) {
            return $this->answer(413, $e->getMessage());
        } catch (LockTimeoutException) {
            // Another delivery to the project held its lock for the whole
            // wait. A 5xx releases the signature, so the sender can send the
            // same request again, and `index:publish` does so by itself.
            return $this->answer(503, 'Another delivery to this project is still being stored. Try again shortly.')
                ->header('Retry-After', (string) BundleStore::WAIT_SECONDS);
        } catch (AccessDeniedHttpException $e) {
            return $this->answer(403, $e->getMessage());
        } catch (InvalidArgumentException $e) {
            return $this->answer(422, $e->getMessage());
        }
    }

    /**
     * Records a verified Index signature for as long as it is fresh, and
     * returns its cache key, or false when it was recorded before.
     */
    private function claim(string $header): string|false
    {
        $key = 'index:webhook:'.hash('sha256', trim($header));

        // A timestamp is accepted up to the tolerance on either side of now.
        return $this->index()->store()->add($key, true, 2 * Signature::TOLERANCE + 1) ? $key : false;
    }

    /**
     * @param  list<string>  $allowed
     */
    private function bundle(string $body, array $allowed): JsonResponse
    {
        $bundle = Bundle::decode($body, $this->bundles()->maxSize());
        $project = $this->project($bundle->project, $allowed);

        if ($project->driver !== 'disk') {
            throw new InvalidArgumentException("Index project [{$project->handle}] doesn't take bundles: set its source driver to disk.");
        }

        $this->bundles()->put($bundle);
        $this->index()->forget($project, $bundle->version);

        return $this->answer(200, "Stored {$project->title} {$bundle->label()}.", [
            'project' => $project->handle,
            'version' => $bundle->version,
            'revision' => $bundle->revision,
        ] + ($bundle->isFolders() ? ['versions' => array_keys($bundle->versions)] : []));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $allowed
     */
    private function clear(array $data, array $allowed): JsonResponse
    {
        $project = $this->project($data['project'] ?? null, $allowed);
        $version = is_string($data['version'] ?? null) ? $data['version'] : null;

        $this->index()->forget($project, $version);

        return $this->answer(200, 'Cleared the caches of '.$project->title.($version === null ? '' : ' '.$version).'.');
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $allowed
     */
    private function pull(array $data, array $allowed): JsonResponse
    {
        $project = $this->project($data['project'] ?? null, $allowed);
        $ref = is_string($data['ref'] ?? null) ? $data['ref'] : null;

        Puller::refs($project);
        $this->bus->dispatch(new PullDocs($project->handle, $ref));

        return $this->answer(202, "Queued a pull of {$project->title}.");
    }

    /**
     * GitHub's push event: queues a pull of every git project with a
     * version on the pushed branch or tag of that repository, among the
     * projects the request is signed for.
     *
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $allowed
     */
    private function push(array $data, array $allowed): JsonResponse
    {
        $repository = is_array($data['repository'] ?? null) ? $data['repository'] : [];
        $urls = array_filter([$repository['clone_url'] ?? null, $repository['ssh_url'] ?? null, $repository['html_url'] ?? null], is_string(...));
        $ref = is_string($data['ref'] ?? null) ? (string) preg_replace('#^refs/(heads|tags)/#', '', $data['ref']) : null;
        $queued = [];

        foreach ($this->index()->projects() as $project) {
            if ($project->driver !== 'git' || $ref === null || ! in_array($project->handle, $allowed, true) || ! self::sameRepository((string) $project->repository, $urls)) {
                continue;
            }

            try {
                $refs = Puller::refs($project);
            } catch (InvalidArgumentException $e) {
                // The project's refs are misconfigured, so the push can't be
                // matched. Report it instead of answering "no version", and
                // still queue the other projects of the repository.
                report($e);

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

    /**
     * @param  list<string>  $allowed
     */
    private function project(mixed $handle, array $allowed): Project
    {
        if (! is_string($handle) || ! isset($this->index()->projects()[$handle])) {
            throw new InvalidArgumentException('Index has no project ['.(is_string($handle) ? $handle : '').'].');
        }

        if (! in_array($handle, $allowed, true)) {
            throw new AccessDeniedHttpException("The request is not signed with the webhook secret of Index project [{$handle}].");
        }

        return $this->index()->project($handle);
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
     * Answers a request refused before its signature was accepted, and
     * counts it against the sender.
     */
    private function refuse(Request $request, int $status, string $message): JsonResponse
    {
        $this->limits->hit(RateLimits::WEBHOOK, $request);

        return $this->answer($status, $message);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function answer(int $status, string $message, array $data = []): JsonResponse
    {
        return new JsonResponse(['message' => $message, ...$data], $status);
    }

    /**
     * Resolved on use: a route keeps its controller, and Octane keeps routes
     * for many requests, while the registry is scoped to one request.
     */
    private function index(): Index
    {
        return app(Index::class);
    }

    private function bundles(): BundleStore
    {
        return app(BundleStore::class);
    }
}
