<?php

declare(strict_types=1);

use Illuminate\Support\Env;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    // Other test processes read the skeleton's .env while they boot.
    $this->folder = sys_get_temp_dir().'/rubric-env-'.bin2hex(random_bytes(6));
    $this->env = $this->folder.'/.env';
    File::ensureDirectoryExists($this->folder);
    $this->app->useEnvironmentPath($this->folder);
});

afterEach(function () {
    Env::getRepository()->clear('RUBRIC_WEBHOOK_SECRET');
    File::deleteDirectory($this->folder);
});

it('adds a webhook secret to the env file and prints it', function () {
    File::put($this->env, 'APP_NAME=Docs');

    expect(Artisan::call('rubric:secret'))->toBe(0);

    $output = Artisan::output();
    expect(File::get($this->env))->toMatch('/\AAPP_NAME=Docs\RRUBRIC_WEBHOOK_SECRET=[0-9a-f]{64}\R\z/')
        ->and($output)->toContain(trim(explode('RUBRIC_WEBHOOK_SECRET=', File::get($this->env))[1]))
        ->toContain('gh secret set RUBRIC_WEBHOOK_SECRET')
        ->not->toContain('config/rubric.php');
});

it('fills in a variable without a value', function (string $line) {
    File::put($this->env, "# RUBRIC_WEBHOOK_SECRET=old\n{$line}\nAPP_NAME=Docs\n");

    $this->artisan('rubric:secret')->assertSuccessful();

    expect(File::get($this->env))->toMatch('/\A# RUBRIC_WEBHOOK_SECRET=old\nRUBRIC_WEBHOOK_SECRET=[0-9a-f]{64}\nAPP_NAME=Docs\n\z/');
})->with(['RUBRIC_WEBHOOK_SECRET=', 'RUBRIC_WEBHOOK_SECRET=""', 'RUBRIC_WEBHOOK_SECRET= # for CI']);

it('replaces a secret only with --force', function () {
    File::put($this->env, "RUBRIC_WEBHOOK_SECRET=old\r\nAPP_NAME=Docs\r\n");

    $this->artisan('rubric:secret')->expectsOutputToContain('already set')->assertSuccessful();
    expect(File::get($this->env))->toBe("RUBRIC_WEBHOOK_SECRET=old\r\nAPP_NAME=Docs\r\n");

    $this->artisan('rubric:secret', ['--force' => true])->assertSuccessful();
    expect(File::get($this->env))->toMatch('/\ARUBRIC_WEBHOOK_SECRET=[0-9a-f]{64}\r\nAPP_NAME=Docs\r\n\z/');
});

it('gives a project a secret of its own', function () {
    File::put($this->env, "RUBRIC_WEBHOOK_SECRET=global\n");

    Artisan::call('rubric:secret', ['project' => 'my-widgets']);

    expect(File::get($this->env))->toMatch('/\ARUBRIC_WEBHOOK_SECRET=global\nRUBRIC_MY_WIDGETS_SECRET=[0-9a-f]{64}\R\z/')
        ->and(Artisan::output())->toContain("'secret' => env('RUBRIC_MY_WIDGETS_SECRET')");
});

it('leaves out the config line for a project that has a secret', function () {
    File::put($this->env, '');
    config(['rubric.projects.widgets.source' => ['driver' => 'disk', 'secret' => 'own']]);

    Artisan::call('rubric:secret', ['project' => 'widgets', '--force' => true]);

    expect(Artisan::output())->not->toContain('config/rubric.php');
});

it('prints only a new secret with --show', function () {
    File::put($this->env, "APP_NAME=Docs\n");

    Artisan::call('rubric:secret', ['--show' => true]);

    expect(Artisan::output())->toMatch('/\A[0-9a-f]{64}\R\z/')
        ->and(File::get($this->env))->toBe("APP_NAME=Docs\n");
});

it('refuses a project it cannot name a variable after', function (string $project) {
    File::put($this->env, '');

    $this->artisan('rubric:secret', ['project' => $project])->assertFailed();

    expect(File::get($this->env))->toBe('');
})->with(['webhook', 'no spaces', "a\nb"]);

it('points to --show without an env file', function () {
    $this->artisan('rubric:secret')->expectsOutputToContain('--show')->assertFailed();

    expect($this->env)->not->toBeFile();
});

it('leaves a secret from the server\'s environment alone', function () {
    File::put($this->env, "APP_NAME=Docs\n");
    Env::getRepository()->set('RUBRIC_WEBHOOK_SECRET', 'from-the-server');

    $this->artisan('rubric:secret', ['--force' => true])->expectsOutputToContain('is set outside')->assertFailed();

    expect(File::get($this->env))->toBe("APP_NAME=Docs\n");
});
