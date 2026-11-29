import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import {
  cpSync,
  mkdirSync,
  mkdtempSync,
  readFileSync,
  rmSync,
  writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import test from 'node:test';

const project = fileURLToPath(new URL('../../', import.meta.url));

function fixture(t) {
  const root = mkdtempSync(join(tmpdir(), 'weaveai-docker-'));
  t.after(() => rmSync(root, { recursive: true, force: true }));
  cpSync(join(project, 'docker'), join(root, 'docker'), { recursive: true });
  for (const file of [
    'composer.json',
    'composer.lock',
    'package.json',
    'package-lock.json',
  ]) {
    cpSync(join(project, file), join(root, file));
  }
  mkdirSync(join(root, 'bin'));
  const log = join(root, 'calls.jsonl');
  const state = join(root, 'images.json');
  writeFileSync(state, '{}');
  writeFileSync(
    join(root, 'bin/docker'),
    `#!/usr/bin/env node
import fs from 'node:fs';
const args = process.argv.slice(2);
fs.appendFileSync(process.env.CALL_LOG, JSON.stringify(args) + '\\n');
const images = JSON.parse(fs.readFileSync(process.env.IMAGE_STATE));
if (args[0] === 'image' && args[1] === 'inspect') {
  const fingerprint = images[args.at(-1)];
  if (!fingerprint) process.exit(1);
  if (args.includes('--format')) console.log(process.env.BAD_FINGERPRINT ? 'wrong' : fingerprint);
} else if (args[0] === 'pull') {
  process.exit(1);
} else if (args[0] === 'build' && args.includes('--target')) {
  const image = args[args.indexOf('--tag') + 1];
  const fingerprint = args[args.indexOf('--build-arg') + 1].split('=')[1];
  images[image] = fingerprint;
  fs.writeFileSync(process.env.IMAGE_STATE, JSON.stringify(images));
}
`,
    { mode: 0o755 },
  );
  const env = {
    ...process.env,
    PATH: `${join(root, 'bin')}:${process.env.PATH}`,
    CALL_LOG: log,
    IMAGE_STATE: state,
    BASE_IMAGE_REPOSITORY: 'test/php',
    FRONTEND_IMAGE_REPOSITORY: 'test/frontend',
    RUNTIME_IMAGE: 'test/web:release',
    PUSH_IMAGES: '0',
  };
  function run(script = 'build-base.sh', extraEnv = {}) {
    writeFileSync(log, '');
    const result = spawnSync('bash', [join(root, 'docker', script)], {
      env: { ...env, ...extraEnv },
      encoding: 'utf8',
    });
    const calls = readFileSync(log, 'utf8')
      .trim()
      .split('\n')
      .filter(Boolean)
      .map(JSON.parse);
    return { ...result, calls };
  }
  return { root, run };
}

test('unchanged dependencies reuse both bases even after application edits', (t) => {
  const { root, run } = fixture(t);
  const first = run();
  assert.equal(first.status, 0, first.stderr);
  assert.equal(
    first.calls.filter(([command]) => command === 'build').length,
    2,
  );
  writeFileSync(join(root, 'application.php'), '<?php // changed application');
  const second = run();
  assert.equal(second.status, 0, second.stderr);
  assert.equal(
    second.calls.filter(([command]) => command === 'build').length,
    0,
  );
});

for (const [file, expectedTarget] of [
  ['composer.lock', 'runtime'],
  ['package-lock.json', 'frontend'],
]) {
  test(`${file} changes rebuild only the corresponding dependency image`, (t) => {
    const { root, run } = fixture(t);
    assert.equal(run().status, 0);
    writeFileSync(
      join(root, file),
      `${readFileSync(join(root, file), 'utf8')}\n`,
    );
    const result = run();
    assert.equal(result.status, 0, result.stderr);
    const builds = result.calls.filter(([command]) => command === 'build');
    assert.equal(builds.length, 1);
    assert.equal(builds[0][builds[0].indexOf('--target') + 1], expectedTarget);
  });
}

test('mismatched cached image identity stops the runtime build', (t) => {
  const { run } = fixture(t);
  assert.equal(run().status, 0);
  const result = run('build-runtime.sh', { BAD_FINGERPRINT: '1' });
  assert.notEqual(result.status, 0);
  assert.match(result.stderr, /fingerprint mismatch/);
  assert.equal(
    result.calls.filter(([command]) => command === 'build').length,
    0,
  );
});

test('runtime build passes both immutable dependency identities without pushing by default', (t) => {
  const { run } = fixture(t);
  const result = run('build-runtime.sh');
  assert.equal(result.status, 0, result.stderr);
  const build = result.calls.find(
    (args) => args[0] === 'build' && !args.includes('--target'),
  );
  assert.ok(build);
  assert.ok(build.includes('test/web:release'));
  for (const name of [
    'BASE_IMAGE=test/php:deps-',
    'FRONTEND_IMAGE=test/frontend:deps-',
    'BASE_FINGERPRINT=',
    'FRONTEND_FINGERPRINT=',
  ]) {
    assert.ok(build.some((argument) => argument.startsWith(name)));
  }
  assert.equal(
    result.calls.filter(([command]) => command === 'push').length,
    0,
  );
});

test('entrypoint rejects missing APP_KEY before invoking PHP or touching /app', () => {
  // Run in a temporary application directory, never against the deployed app.
  const root = mkdtempSync(join(tmpdir(), 'weaveai-entrypoint-'));
  try {
    const source = readFileSync(join(project, 'docker/entrypoint.sh'), 'utf8');
    const script = join(root, 'entrypoint.sh');
    writeFileSync(script, source.replace('cd /app', 'cd "$TEST_APP_DIR"'));
    const result = spawnSync('sh', [script, 'web'], {
      env: { ...process.env, APP_KEY: '', TEST_APP_DIR: root },
      encoding: 'utf8',
    });
    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /APP_KEY is required/);
  } finally {
    rmSync(root, { recursive: true, force: true });
  }
});

for (const [service, failure, forbidden] of [
  ['init', 'app:check-services', 'migrate'],
  ['init', 'migrate', 'frankenphp'],
  ['web', 'view:cache', 'frankenphp'],
]) {
  test(`${service} exits when ${failure} fails and does not continue startup`, (t) => {
    const root = mkdtempSync(join(tmpdir(), 'weaveai-startup-'));
    t.after(() => rmSync(root, { recursive: true, force: true }));
    const log = join(root, 'calls.log');
    mkdirSync(join(root, 'bin'));
    writeFileSync(log, '');
    writeFileSync(
      join(root, 'bin/php'),
      '#!/bin/sh\nprintf "%s\\n" "$*" >> "$CALL_LOG"\nif [ "$2" = "$FAIL_COMMAND" ]; then exit 23; fi\n',
      { mode: 0o755 },
    );
    writeFileSync(
      join(root, 'bin/frankenphp'),
      '#!/bin/sh\necho frankenphp >> "$CALL_LOG"\n',
      { mode: 0o755 },
    );
    const script = join(root, 'entrypoint.sh');
    writeFileSync(
      script,
      readFileSync(join(project, 'docker/entrypoint.sh'), 'utf8').replace(
        'cd /app',
        'cd "$TEST_APP_DIR"',
      ),
    );
    const result = spawnSync('sh', [script, service], {
      env: {
        ...process.env,
        PATH: `${join(root, 'bin')}:${process.env.PATH}`,
        APP_KEY: 'test-only',
        TEST_APP_DIR: root,
        CALL_LOG: log,
        FAIL_COMMAND: failure,
      },
      encoding: 'utf8',
    });
    assert.equal(result.status, 23, result.stderr);
    const calls = readFileSync(log, 'utf8');
    assert.match(calls, new RegExp(failure));
    if (forbidden !== failure) assert.ok(!calls.includes(forbidden));
  });
}
