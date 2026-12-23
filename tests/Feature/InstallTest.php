<?php

declare(strict_types=1);

use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Onelegdev\Rubric\Console\Commands\InstallCommand;

beforeEach(function () {
    $this->layouts = sys_get_temp_dir().'/rubric-layouts-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->layouts);
    View::addNamespace('layouts', $this->layouts);

    // Other test processes read the skeleton's config folder while they boot.
    $this->config = sys_get_temp_dir().'/rubric-config-'.bin2hex(random_bytes(6));
    $this->app->useConfigPath($this->config);

    File::delete(resource_path('css/app.css'));
});

afterEach(function () {
    File::deleteDirectory($this->layouts);
    File::deleteDirectory($this->config);
    File::delete(resource_path('css/app.css'));
});

it('publishes the config and keeps one that exists', function () {
    $this->artisan('rubric:install')->assertSuccessful();

    expect(config_path('rubric.php'))->toBeFile();

    File::put(config_path('rubric.php'), '<?php return [];');

    $this->artisan('rubric:install')->expectsOutputToContain('exists')->assertSuccessful();
    expect(File::get(config_path('rubric.php')))->toBe('<?php return [];');

    $this->artisan('rubric:install', ['--force' => true])->assertSuccessful();
    expect(File::get(config_path('rubric.php')))->toBe(File::get(__DIR__.'/../../config/rubric.php'));
});

it('falls back to the standalone layout when the app has none', function () {
    $this->artisan('rubric:install')
        ->expectsOutputToContain('standalone layout')
        ->doesntExpectOutputToContain('never echoes')
        ->assertSuccessful();
});

it('finds a complete app layout', function () {
    File::put($this->layouts.'/app.blade.php', '<head><title>{{ $title }}</title><link rel="canonical" href="{{ $canonical }}"></head>{{ $slot }}');

    $this->artisan('rubric:install')
        ->expectsOutputToContain('layouts::app')
        ->expectsOutputToContain('found')
        ->doesntExpectOutputToContain('never echoes')
        ->doesntExpectOutputToContain('no description')
        ->assertSuccessful();
});

it('explains what an app layout misses', function () {
    File::put($this->layouts.'/app.blade.php', '<head><title>Acme</title></head><main></main>');

    $this->artisan('rubric:install')
        ->expectsOutputToContain('never echoes $slot')
        ->expectsOutputToContain('never echoes $title')
        ->expectsOutputToContain("<title>{{ \$title ?? config('app.name') }}</title>")
        ->expectsOutputToContain('no description, canonical or noindex tags')
        ->expectsOutputToContain('<link rel="canonical" href="{{ $canonical }}">')
        ->assertSuccessful();
});

it('checks the layout a project names', function () {
    File::put($this->layouts.'/docs.blade.php', '{{ $slot }}');
    config(['rubric.projects' => [
        'handbook' => ['layout' => 'layouts::docs'],
        'guides' => ['layout' => 'layouts::missing'],
    ]]);

    $this->artisan('rubric:install')
        ->expectsOutputToContain('layouts::docs')
        ->expectsOutputToContain('never echoes $title')
        ->expectsOutputToContain("names the layout [layouts::missing], which doesn't exist")
        ->doesntExpectOutputToContain('standalone layout')
        ->assertSuccessful();
});

it('warns about a layout that fails for guests', function (string $layout) {
    File::put($this->layouts.'/app.blade.php', $layout);

    $this->artisan('rubric:install')
        ->expectsOutputToContain('needs a signed-in user')
        ->assertSuccessful();
})->with([
    'the auth helper' => '{{ $slot }} {{ auth()->user()->name }}',
    'a guard' => "{{ \$slot }} {{ auth('admin')->user()->name }}",
    'the facade' => '{{ $slot }} {{ Auth::user()->initials() }}',
    'the request' => '{{ $slot }} {{ request()->user()->name }}',
    'a component attribute' => '{{ $slot }} <x-menu :name="auth()->user()->name" />',
]);

it('says nothing about a layout that works for guests', function (string $layout) {
    File::put($this->layouts.'/app.blade.php', $layout);

    $this->artisan('rubric:install')
        ->doesntExpectOutputToContain('needs a signed-in user')
        ->assertSuccessful();
})->with([
    'no user' => '{{ $slot }}',
    'a nullsafe call' => '{{ $slot }} {{ auth()->user()?->name }}',
    'a fallback' => "{{ \$slot }} {{ auth()->user()->name ?? 'Guest' }}",
    'an auth block' => '{{ $slot }} @auth {{ auth()->user()->name }} @endauth',
    'a guest block with an else' => '{{ $slot }} @guest Sign in @else {{ auth()->user()->name }} @endguest',
    'a comment' => '{{ $slot }} {{-- auth()->user()->name --}}',
    'a missing component' => '{{ $slot }} <x-missing />',
]);

it('follows the views a layout is built from', function () {
    // The shape of the Livewire starter kit's layout.
    File::ensureDirectoryExists($this->layouts.'/app');
    File::put($this->layouts.'/app.blade.php', '<x-layouts::app.sidebar>{{ $slot }}</x-layouts::app.sidebar>');
    File::put($this->layouts.'/app/sidebar.blade.php', "@include('layouts::app') @include('layouts::user') {{ \$slot }}");
    File::put($this->layouts.'/user.blade.php', '{{ auth()->user()->name }}');

    $this->artisan('rubric:install')
        ->expectsOutputToContain('user.blade.php reads one')
        ->assertSuccessful();
});

it('lets a layout need a user when every project in it does', function (array $middleware) {
    File::put($this->layouts.'/app.blade.php', '{{ $slot }} {{ auth()->user()->name }}');
    config(['rubric.projects' => ['handbook' => ['middleware' => $middleware]]]);

    $this->artisan('rubric:install')
        ->doesntExpectOutputToContain('needs a signed-in user')
        ->assertSuccessful();

    config(['rubric.projects.guides' => ['middleware' => ['web']]]);

    $this->artisan('rubric:install')
        ->expectsOutputToContain('needs a signed-in user')
        ->assertSuccessful();
})->with([
    'the alias' => [['web', 'auth']],
    'a guard' => [['web', 'auth:admin']],
    'the class' => [['web', Authenticate::class]],
    'basic auth' => [['web', 'auth.basic']],
]);

it('prints the Tailwind source line relative to the app stylesheet', function () {
    File::ensureDirectoryExists(resource_path('css'));
    File::put(resource_path('css/app.css'), '@import "tailwindcss";');

    $this->artisan('rubric:install')
        ->expectsOutputToContain('@source "../../vendor/onelegdev/rubric/resources/views";')
        ->assertSuccessful();

    File::append(resource_path('css/app.css'), "\n@source \"../../vendor/onelegdev/rubric/resources/views\";");

    $this->artisan('rubric:install')
        ->expectsOutputToContain('scans Rubric\'s views')
        ->doesntExpectOutputToContain('@source "')
        ->assertSuccessful();
});

it('warns when the app stylesheet prefixes Tailwind classes', function (string $import) {
    File::ensureDirectoryExists(resource_path('css'));
    File::put(resource_path('css/app.css'), $import."\n@source \"../../vendor/onelegdev/rubric/resources/views\";");

    $this->artisan('rubric:install')
        ->expectsOutputToContain('scans Rubric\'s views')
        ->expectsOutputToContain("prefixes Tailwind's classes with [tw:]")
        ->assertSuccessful();
})->with([
    '@import "tailwindcss" prefix(tw);',
    "@import 'tailwindcss/utilities.css' layer(utilities) prefix(tw);",
]);

it('says nothing about a prefix the stylesheet does not set', function () {
    File::ensureDirectoryExists(resource_path('css'));
    File::put(resource_path('css/app.css'), "@import \"tailwindcss\";\n/* prefix(tw) is not used here */");

    $this->artisan('rubric:install')
        ->doesntExpectOutputToContain('prefixes Tailwind')
        ->assertSuccessful();
});

it('finds the relative path between two folders', function (string $from, string $to, string $path) {
    expect(InstallCommand::relativePath($from, $to))->toBe($path);
})->with([
    ['/app/resources/css', '/app/vendor/onelegdev/rubric/resources/views', '../../vendor/onelegdev/rubric/resources/views'],
    ['C:\\app\\resources\\css', 'C:\\app\\vendor\\x', '../../vendor/x'],
    ['/app', '/app', '.'],
]);
