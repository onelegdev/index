<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Delivery;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Process\Factory as Process;
use InvalidArgumentException;
use Onelegdev\Rubric\Projects\Project;
use Onelegdev\Rubric\Rubric;
use Onelegdev\Rubric\Sources\Bundle;
use Onelegdev\Rubric\Sources\BundleStore;
use Onelegdev\Rubric\Sources\PathSource;
use RuntimeException;

/**
 * Pulls a git project's versions onto the storage disk: each configured
 * ref is shallow-cloned and only its docs folder is kept, as a bundle
 * whose revision is the commit. A ref whose commit hasn't moved is skipped
 * without cloning.
 */
final readonly class Puller
{
    public function __construct(
        private Rubric $rubric,
        private BundleStore $store,
        private Process $process,
        private Filesystem $files,
    ) {}

    /**
     * @param  string|null  $ref  Pull only the versions on this ref, as a push to it reports
     * @return array<string, string> What happened to each version, keyed by label: pulled, unchanged or removed
     *
     * @throws InvalidArgumentException when the project can't be pulled
     * @throws RuntimeException when git fails
     */
    public function pull(Project $project, ?string $ref = null): array
    {
        $refs = self::refs($project);
        $results = [];

        foreach ($refs as $label => $versionRef) {
            // PHP keeps a label such as `2` as an integer key.
            $label = (string) $label;

            if ($ref !== null && $versionRef !== $ref && $label !== $ref) {
                continue;
            }

            $results[$label] = $this->pullVersion($project, $label, $versionRef);
        }

        // Versions taken out of the config stop being served.
        if ($ref === null) {
            foreach (array_keys($this->store->versions($project->handle)) as $label) {
                if (! isset($refs[$label])) {
                    $this->store->remove($project->handle, (string) $label);
                    $results[(string) $label] = 'removed';
                }
            }
        }

        // A ref whose commit hasn't moved changed nothing, so a scheduled
        // pull that finds no new commit keeps every cache.
        if (array_diff($results, ['unchanged']) !== []) {
            $this->rubric->forget($project);
        }

        return $results;
    }

    /**
     * The ref of every configured version, keyed by label: its `ref`, or a
     * branch named after the label.
     *
     * @return array<string, string>
     */
    public static function refs(Project $project): array
    {
        if ($project->driver !== 'git' || $project->repository === null) {
            throw new InvalidArgumentException("Rubric project [{$project->handle}] is not pulled from git: give it a git source with a [url].");
        }

        if (! is_array($project->versions) || $project->versions === []) {
            throw new InvalidArgumentException("Rubric project [{$project->handle}] needs [versions] that map each label to a git ref, such as '2.x' => ['ref' => 'main'].");
        }

        $refs = [];
        $list = array_is_list($project->versions);

        foreach ($project->versions as $key => $value) {
            [$label, $ref] = match (true) {
                is_int($key) && is_string($value) => [$value, $value],
                // PHP keeps a label such as `2` as an integer key, but in a
                // list an integer key is a position and names no version.
                is_int($key) && $list => throw new InvalidArgumentException("The [versions] of Rubric project [{$project->handle}] must map each label to a git ref."),
                is_array($value) && is_string($value['ref'] ?? null) => [(string) $key, $value['ref']],
                default => [(string) $key, (string) $key],
            };

            if ($ref === '' || str_starts_with($ref, '-') || preg_match('/[\s\x00-\x1f~^:?*\[\\\\]/', $ref) === 1) {
                throw new InvalidArgumentException("The git ref [{$ref}] of Rubric project [{$project->handle}] {$label} is not a branch or tag name.");
            }

            $refs[$label] = $ref;
        }

        if (str_starts_with($project->repository, '-')) {
            throw new InvalidArgumentException("The git [url] of Rubric project [{$project->handle}] is not a repository URL.");
        }

        return $refs;
    }

    private function pullVersion(Project $project, string $label, string $ref): string
    {
        $url = (string) $project->repository;
        $commit = $this->remoteCommit($url, $ref);

        if ($commit !== null && ($this->store->versions($project->handle)[$label]['revision'] ?? null) === $commit) {
            return 'unchanged';
        }

        $directory = sys_get_temp_dir().'/rubric-pull-'.bin2hex(random_bytes(6));

        try {
            $this->git(['clone', '--depth', '1', '--branch', $ref, '--single-branch', '--no-tags', $url, $directory], "clone [{$ref}] of", $url);

            $commit = trim($this->git(['-C', $directory, 'rev-parse', 'HEAD'], 'read the commit of', $url));
            $source = new PathSource($directory.'/'.$project->repositoryPath);

            if ($source->files() === []) {
                throw new RuntimeException("[{$ref}] of ".self::mask($url)." has no docs in [{$project->repositoryPath}].");
            }

            // Pulled docs never ran anywhere, so they carry no snapshots but committed ones.
            $this->store->put(Bundle::fromSource($source, $project->handle, $label, revision: $commit, ref: $ref));
        } finally {
            $this->files->deleteDirectory($directory);
        }

        return 'pulled';
    }

    /**
     * The commit a branch or tag points at, without cloning.
     */
    private function remoteCommit(string $url, string $ref): ?string
    {
        $output = $this->git(['ls-remote', $url, 'refs/heads/'.$ref, 'refs/tags/'.$ref, 'refs/tags/'.$ref.'^{}'], 'list the refs of', $url);
        $commits = [];

        foreach (preg_split('/\r\n|\n|\r/', trim($output)) ?: [] as $line) {
            if (preg_match('/^([0-9a-f]{40,64})\s+(\S+)$/', $line, $match) === 1) {
                $commits[$match[2]] = $match[1];
            }
        }

        return $commits['refs/tags/'.$ref.'^{}'] ?? $commits['refs/tags/'.$ref] ?? $commits['refs/heads/'.$ref] ?? null;
    }

    /**
     * @param  list<string>  $arguments
     */
    private function git(array $arguments, string $action, string $url): string
    {
        $result = $this->process
            ->newPendingProcess()
            ->timeout(300)
            ->env(['GIT_TERMINAL_PROMPT' => '0'])
            ->run(['git', ...$arguments]);

        if ($result->failed()) {
            throw new RuntimeException(sprintf('Git could not %s [%s]: %s', $action, self::mask($url), self::mask(trim($result->errorOutput()))));
        }

        return $result->output();
    }

    /**
     * Hides credentials in a repository URL, such as a token in https://token@github.com/….
     */
    public static function mask(string $text): string
    {
        return (string) preg_replace('#(://)[^/@\s]+@#', '$1***@', $text);
    }
}
