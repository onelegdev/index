<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown\Extensions\Containers;

use Illuminate\Contracts\View\Factory;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\ExtensionInterface;

/**
 * VitePress-style containers: note, info, tip, warning, danger, details and
 * code-group.
 */
final readonly class ContainerExtension implements ExtensionInterface
{
    public function __construct(private Factory $views) {}

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment
            ->addBlockStartParser(new ContainerStartParser, 80)
            ->addRenderer(Container::class, new ContainerRenderer($this->views));
    }
}
