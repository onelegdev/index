<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Console\Commands;

use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Process\Factory as Process;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Onelegdev\Rubric\Delivery\Signature;
use Onelegdev\Rubric\Delivery\VersionLabel;
use Onelegdev\Rubric\Examples\ExampleRepository;
use Onelegdev\Rubric\Examples\ExampleResolver;
use Onelegdev\Rubric\Examples\Snapshotter;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Sources\Bundle;
use Onelegdev\Rubric\Sources\BundleStore;
use Onelegdev\Rubric\Versions\VersionSet;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Throwable;

#[AsCommand(name: 'rubric:publish')]
final class PublishCommand extends Command
{
    protected $signature = 'rubric:publish
        {project : The project handle, on this app and on the docs site}
        {--label= : The version to publish as, such as 1.x; read from composer.json\'s branch alias, the branch or the tag when left out. Not for a project that keeps its versions as folders}
        {--url= : The docs site\'s webhook URL, to upload the bundle to or, with --disk, to call afterwards}
        {--disk= : A filesystem disk that the docs site reads, such as a bucket, to write the bundle into}';

    protected $description = 'Bundle this version\'s docs and example snapshots, or every version folder, and deliver them to a docs site';

    public function handle(Rubric $rubric, Snapshotter $snapshotter, ExampleResolver $examples, BundleStore $store, Http $http, Process $process): int
    {
        $url = $this->stringOption('url');
        $disk = $this->stringOption('disk');
        $secret = config('rubric.webhook.secret');
        $secret = is_string($secret) && $secret !== '' ? $secret : null;

        if ($url === null && $disk === null) {
            $this->components->error('Give the docs site\'s webhook with --url, or a disk it reads with --disk.');

            return self::FAILURE;
        }

        if ($url !== null && $secret === null) {
            $this->components->error('Set RUBRIC_WEBHOOK_SECRET to the docs site\'s secret, so the webhook accepts the request.');

            return self::FAILURE;
        }

        try {
            $project = $rubric->project((string) $this->argument('project'));

            $versions = $rubric->versions($project);

            if ($versions->isVersioned()) {
                if ($this->stringOption('label') !== null) {
                    throw new InvalidArgumentException("Rubric project [{$project->handle}] keeps its versions as folders, which name them: leave out --label.");
                }

                $bundle = $this->folders($rubric, $snapshotter, $examples, $project, $versions);
            } else {
                $label = $this->stringOption('label') ?? VersionLabel::resolve($this->composer(), $this->branch($process), $this->tag($process));
                $bundle = $this->bundle($rubric, $snapshotter, $project, $label);
            }
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $summary = sprintf('%s %s (%d %s, revision %s)', $project->title, $bundle->label(), count($bundle->files), Str::plural('file', count($bundle->files)), substr($bundle->revision, 0, 12));

        try {
            if ($disk !== null) {
                $store->put($bundle, $disk);
                $this->components->info("Wrote {$summary} to the [{$disk}] disk.");

                if ($url === null) {
                    $this->components->warn('The docs site keeps serving its cached copy until its cache is cleared: pass --url to have it cleared now.');

                    return self::SUCCESS;
                }

                $this->send($http, $url, (string) $secret, 'clear', (string) json_encode(['project' => $bundle->project, 'version' => $bundle->version]), 'application/json');
                $this->components->info('The docs site cleared its cache for that version.');

                return self::SUCCESS;
            }

            $this->send($http, (string) $url, (string) $secret, 'bundle', $bundle->encode(), 'application/octet-stream');
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info("Published {$summary} to [{$url}].");

        return self::SUCCESS;
    }

    /**
     * Every file of the docs folder, with fresh snapshots of its examples in
     * place of any committed ones.
     */
    private function bundle(Rubric $rubric, Snapshotter $snapshotter, Project $project, string $label): Bundle
    {
        $source = $rubric->source($project);
        $files = [];

        foreach ($source->files() as $file) {
            if (! str_starts_with($file, ExampleRepository::SNAPSHOTS.'/')) {
                $files[$file] = $source->get($file);
            }
        }

        if ($files === []) {
            throw new InvalidArgumentException("Rubric project [{$project->handle}] has no docs to publish.");
        }

        $snapshots = $project->trusted ? $snapshotter->capture($project, null) : [];

        if ($snapshots !== []) {
            $this->components->info(sprintf('Captured %d %s.', count($snapshots), Str::plural('snapshot', count($snapshots))));
        }

        $files = [...$files, ...$snapshots];
        ksort($files, SORT_STRING);

        return new Bundle($project->handle, $label, $files, Bundle::hash($files), null, new DateTimeImmutable);
    }

    /**
     * Every version folder in one bundle, each under its label. The folder
     * of the installed version gets fresh snapshots in place of committed
     * ones; the others keep the snapshots committed with them, because
     * their code isn't installed.
     */
    private function folders(Rubric $rubric, Snapshotter $snapshotter, ExampleResolver $examples, Project $project, VersionSet $versions): Bundle
    {
        $live = $project->trusted ? $examples->liveVersion($project) : null;

        if ($project->trusted && $project->package !== null && $live === null) {
            $this->components->warn("No version folder matches the installed version of [{$project->package}], so every version keeps the snapshots committed with it.");
        }

        $files = [];
        $options = [];

        foreach ($versions->all() as $version) {
            $source = $rubric->source($project, $version);
            $fresh = $live?->label === $version->label;
            $own = [];

            foreach ($source->files() as $file) {
                if (! $fresh || ! str_starts_with($file, ExampleRepository::SNAPSHOTS.'/')) {
                    $own[$file] = $source->get($file);
                }
            }

            if ($own === []) {
                throw new InvalidArgumentException("Rubric project [{$project->handle}] has no docs to publish in its version folder [{$version->path}].");
            }

            if ($fresh) {
                $snapshots = $snapshotter->capture($project, $version);
                $own = [...$own, ...$snapshots];

                if ($snapshots !== []) {
                    $this->components->info(sprintf('Captured %d %s of %s.', count($snapshots), Str::plural('snapshot', count($snapshots)), $version->label));
                }
            }

            foreach ($own as $path => $contents) {
                $files[$version->label.'/'.$path] = $contents;
            }

            $options[$version->label] = array_filter([
                'status' => $version->declaredStatus?->value,
                'security_until' => $version->securityUntil?->format('Y-m-d'),
                'aliases' => $version->aliases === [] ? null : $version->aliases,
            ], fn (mixed $value): bool => $value !== null);
        }

        ksort($files, SORT_STRING);

        return new Bundle($project->handle, null, $files, Bundle::hash($files), null, new DateTimeImmutable, $options);
    }

    private function send(Http $http, string $url, string $secret, string $event, string $body, string $type): Response
    {
        // A hiccup on the network or the docs site shouldn't fail CI, so
        // connection errors, 429 and 5xx are tried again. The webhook takes
        // each signature once, so every attempt is signed anew.
        $response = $http->timeout(120)
            ->retry([1_000, 5_000], when: fn (Throwable $e): bool => $e instanceof ConnectionException
                || ($e instanceof RequestException && ($e->response->serverError() || $e->response->status() === 429)), throw: false)
            ->withHeaders(['X-Rubric-Event' => $event, 'Accept' => 'application/json'])
            ->withRequestMiddleware(fn (RequestInterface $request): RequestInterface => $request->withHeader(Signature::HEADER, Signature::sign($body, $secret)))
            ->withBody($body, $type)
            ->post($url);

        if ($response->failed()) {
            $message = $response->json('message');
            $message = is_string($message) ? $message : '';

            throw new InvalidArgumentException(sprintf(
                'The docs site answered %d%s.%s',
                $response->status(),
                $message === '' ? '' : ': '.rtrim($message, '.'),
                $response->status() === 413 && ! str_contains($message, 'max_bundle_size') ? $this->uploadLimits(strlen($body)) : '',
            ));
        }

        return $response;
    }

    /**
     * What to change after a 413 that Rubric didn't send itself: Rubric names
     * its own limit, but the web server and PHP refuse a body before Rubric
     * sees it. The bundle is the request's raw body, not an uploaded file.
     */
    private function uploadLimits(int $bytes): string
    {
        return sprintf(
            ' The upload is %s bytes, more than the web server or PHP there accepts: raise client_max_body_size in nginx and post_max_size in PHP. upload_max_filesize doesn\'t limit it, but post_max_size should stay the larger of the two. If the host has a fixed limit, write the bundle into a bucket with --disk.',
            number_format($bytes),
        );
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function composer(): ?array
    {
        $file = $this->root().'/composer.json';
        $composer = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($composer) ? $composer : null;
    }

    /**
     * GitHub Actions names the branch or tag it builds; elsewhere git does,
     * unless the checkout is detached.
     */
    private function branch(Process $process): ?string
    {
        if (getenv('GITHUB_REF_TYPE') !== false) {
            return getenv('GITHUB_REF_TYPE') === 'branch' ? ($this->env('GITHUB_HEAD_REF') ?? $this->env('GITHUB_REF_NAME')) : null;
        }

        return $this->git($process, ['git', 'symbolic-ref', '--short', '-q', 'HEAD']);
    }

    private function tag(Process $process): ?string
    {
        if (getenv('GITHUB_REF_TYPE') !== false) {
            return getenv('GITHUB_REF_TYPE') === 'tag' ? $this->env('GITHUB_REF_NAME') : null;
        }

        return $this->git($process, ['git', 'describe', '--tags', '--exact-match', 'HEAD']);
    }

    /**
     * @param  list<string>  $command
     */
    private function git(Process $process, array $command): ?string
    {
        $result = $process->newPendingProcess()->path($this->root())->run($command);
        $output = trim($result->output());

        return $result->successful() && $output !== '' ? $output : null;
    }

    private function env(string $name): ?string
    {
        $value = getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function root(): string
    {
        return defined('TESTBENCH_WORKING_PATH') ? (string) constant('TESTBENCH_WORKING_PATH') : base_path();
    }

    private function stringOption(string $name): ?string
    {
        $value = $this->option($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
