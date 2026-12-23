/*
 * Builds the default kit's views the way a host app does: Tailwind run from
 * the app, with Rubric installed under vendor/ and the @source line that
 * rubric:install prints. Each stylesheet in tests/Fixtures/tailwind is one
 * kind of host app. Run with `npm test`.
 */
import { test, before } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { cpSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const fixtures = join(root, 'tests/Fixtures/tailwind');
const host = join(root, 'build/tailwind-host');
const cli = join(root, 'node_modules/@tailwindcss/cli/dist/index.mjs');

// The colour families the kit's views use. A host app's theme has to keep
// them, so docs/03-customizing/01-kits.md lists them: keep the two in step.
const kitColours = ['amber', 'black', 'emerald', 'indigo', 'red', 'sky', 'white', 'zinc'];

function tailwind(cwd, input) {
    execFileSync(process.execPath, [cli, '--cwd', cwd, '--input', input, '--output', 'out.css'], { stdio: 'pipe' });

    return readFileSync(join(cwd, 'out.css'), 'utf8');
}

/** The class selectors a stylesheet defines, such as `.dark\:bg-zinc-900`. */
function classes(css) {
    return new Set([...css.matchAll(/^\s*(\.(?:\\.|[^\s,{\\])+)/gm)].map((match) => match[1]));
}

/** Builds a fixture as the host app's resources/css/app.css. */
function build(fixture) {
    writeFileSync(join(host, 'resources/css/app.css'), readFileSync(join(fixtures, `${fixture}.css`)));

    return tailwind(host, 'resources/css/app.css');
}

let reference;

before(() => {
    rmSync(host, { recursive: true, force: true });
    mkdirSync(join(host, 'resources/css'), { recursive: true });
    cpSync(join(root, 'resources/views'), join(host, 'vendor/onelegdev/rubric/resources/views'), { recursive: true });

    // Like a Laravel app, which keeps vendor/ out of git, so Tailwind's
    // automatic source detection skips it and only @source reaches it.
    writeFileSync(join(host, '.gitignore'), '/vendor\n/node_modules\n');
    execFileSync('git', ['init', '--quiet'], { cwd: host });

    // Every class the kit's views need, and nothing else.
    mkdirSync(join(host, 'reference'));
    writeFileSync(join(host, 'reference/app.css'), '@import "tailwindcss" source(none);\n@source "../vendor/onelegdev/rubric/resources/views";\n');
    reference = tailwind(join(host, 'reference'), 'app.css');
});

test('the reference build has the kit classes', () => {
    assert.ok(classes(reference).size > 300, `only ${classes(reference).size} classes`);
});

test("rubric:install's @source line gives the host every kit class", () => {
    assert.deepEqual([...classes(build('default'))].sort(), [...classes(reference)].sort());
});

test('without the @source line the host gets no kit classes', () => {
    assert.equal(classes(build('without-source')).size, 0);
});

test('a prefixed host build generates none of the kit classes', () => {
    // The kit's views use unprefixed classes, which Tailwind ignores once the
    // app sets a prefix, so such an app needs the standalone layout's
    // prebuilt stylesheet or its own kit.
    assert.equal(classes(build('prefix')).size, 0);
});

test('the kit uses only the colour families the docs list', () => {
    const used = new Set([...reference.matchAll(/var\(--color-([a-z]+)/g)].map((match) => match[1]));

    assert.deepEqual([...used].sort(), kitColours);
});

test("a theme that changes the kit's colours keeps every class and uses the app's values", () => {
    const css = build('theme-override');

    assert.deepEqual([...classes(css)].sort(), [...classes(reference)].sort());
    assert.match(css, /--color-zinc-500: #123456/);
    assert.match(css, /--color-indigo-600: #654321/);
});

test("a theme that drops the kit's colour families loses only their classes", () => {
    const kept = classes(build('theme-reset'));
    const lost = [...classes(reference)].filter((name) => !kept.has(name));
    const dropped = kitColours.filter((colour) => colour !== 'white');

    assert.ok(lost.length > 0);

    for (const name of lost) {
        assert.ok(dropped.some((colour) => name.includes(colour)), `${name} uses no dropped colour`);
    }
});
