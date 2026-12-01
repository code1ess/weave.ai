import test from 'node:test';
import assert from 'node:assert/strict';
import {
  createPasskey,
  signInWithPasskey,
  securityRequest,
  decodeBase64Url,
  encodeBase64Url,
  securityError,
} from './security.ts';

const bytes = (values) => Uint8Array.from(values).buffer;
const summary = {
  id: 1,
  name: 'My passkey',
  created_at: '2026-11-30T12:00:00Z',
  last_used_at: null,
};
const json = (value, status = 200) =>
  new Response(JSON.stringify(value), {
    status,
    headers: { 'Content-Type': 'application/json' },
  });

function globals(t, credentials = {}) {
  const locations = [];
  for (const [name, value] of Object.entries({
    document: { cookie: 'XSRF-TOKEN=encoded%2Btoken' },
    navigator: { credentials },
    window: {
      isSecureContext: true,
      PublicKeyCredential: class {},
      location: { assign: (url) => locations.push(url) },
    },
  })) {
    const original = Object.getOwnPropertyDescriptor(globalThis, name);
    Object.defineProperty(globalThis, name, { configurable: true, value });
    t.after(() =>
      original
        ? Object.defineProperty(globalThis, name, original)
        : delete globalThis[name],
    );
  }
  return locations;
}

test('base64url preserves binary challenge and credential bytes', () => {
  const source = bytes([0, 1, 127, 128, 254, 255]);
  const encoded = encodeBase64Url(source);
  assert.doesNotMatch(encoded, /[+/=]/);
  assert.deepEqual(decodeBase64Url(encoded), new Uint8Array(source));
});

test('credential creation decodes server options and saves once without a second authentication', async (t) => {
  let creations = 0;
  globals(t, {
    create: async ({ publicKey }) => {
      creations++;
      assert.deepEqual(publicKey.challenge, new Uint8Array([1, 2, 255]));
      assert.deepEqual(publicKey.user.id, new Uint8Array([4, 5, 6]));
      assert.deepEqual(
        publicKey.excludeCredentials[0].id,
        new Uint8Array([7, 8]),
      );
      return {
        rawId: bytes([9, 10]),
        response: {
          clientDataJSON: bytes([11]),
          attestationObject: bytes([12]),
          getTransports: () => ['internal'],
        },
      };
    },
    get: () => assert.fail('Creation must not require a second authentication'),
  });
  const calls = [];
  t.mock.method(globalThis, 'fetch', async (url, options) => {
    calls.push(url);
    assert.equal(options.headers['X-XSRF-TOKEN'], 'encoded+token');
    assert.equal(options.credentials, 'same-origin');
    if (url.endsWith('/options')) {
      return json({
        publicKey: {
          challenge: encodeBase64Url(bytes([1, 2, 255])),
          user: {
            id: encodeBase64Url(bytes([4, 5, 6])),
            name: 'User',
            displayName: 'User',
          },
          excludeCredentials: [
            { type: 'public-key', id: encodeBase64Url(bytes([7, 8])) },
          ],
        },
      });
    }

    assert.deepEqual(JSON.parse(options.body), {
      name: 'My passkey',
      id: encodeBase64Url(bytes([9, 10])),
      clientDataJSON: encodeBase64Url(bytes([11])),
      attestationObject: encodeBase64Url(bytes([12])),
      transports: ['internal'],
    });
    return json({ passkey: summary }, 201);
  });
  assert.deepEqual(await createPasskey('My passkey'), summary);
  assert.equal(creations, 1);
  assert.deepEqual(calls, [
    '/settings/security/passkeys/options',
    '/settings/security/passkeys',
  ]);
});

test('successful passkey assertion navigates home only after server verification', async (t) => {
  const locations = globals(t, {
    get: async ({ publicKey }) => {
      assert.deepEqual(publicKey.challenge, new Uint8Array([1]));
      return {
        rawId: bytes([2]),
        response: {
          clientDataJSON: bytes([3]),
          authenticatorData: bytes([4]),
          signature: bytes([5]),
          userHandle: bytes([6]),
        },
      };
    },
  });
  t.mock.method(globalThis, 'fetch', async (url, options) => {
    if (url.endsWith('/options')) {
      return json({ publicKey: { challenge: encodeBase64Url(bytes([1])) } });
    }

    assert.deepEqual(locations, []);
    assert.equal(
      JSON.parse(options.body).userHandle,
      encodeBase64Url(bytes([6])),
    );
    return json({ redirect: '/' });
  });
  await signInWithPasskey();
  assert.deepEqual(locations, ['/']);
});

test('a cancelled browser prompt never saves a credential', async (t) => {
  globals(t, {
    create: async () => {
      throw new DOMException('Cancelled', 'NotAllowedError');
    },
  });
  const calls = [];
  t.mock.method(globalThis, 'fetch', async (url) => {
    calls.push(url);
    return json({ publicKey: { challenge: 'AQ', user: { id: 'Ag' } } });
  });
  await assert.rejects(
    createPasskey('Cancelled'),
    (error) =>
      securityError(error) === 'Passkey request was cancelled or timed out.',
  );
  assert.deepEqual(calls, ['/settings/security/passkeys/options']);
});

test('rejected server assertions do not sign in or navigate away', async (t) => {
  const locations = globals(t, {
    get: async () => ({
      rawId: bytes([2]),
      response: {
        clientDataJSON: bytes([3]),
        authenticatorData: bytes([4]),
        signature: bytes([5]),
        userHandle: bytes([6]),
      },
    }),
  });
  t.mock.method(globalThis, 'fetch', async (url) =>
    url.endsWith('/options')
      ? json({ publicKey: { challenge: 'AQ' } })
      : json({ errors: { passkey: ['Verification rejected'] } }, 422),
  );
  await assert.rejects(signInWithPasskey(), /Verification rejected/);
  assert.deepEqual(locations, []);
});

test('expired sessions cannot be mistaken for successful credential saves', async (t) => {
  globals(t);
  t.mock.method(
    globalThis,
    'fetch',
    async () =>
      new Response('<html>Sign in</html>', {
        headers: { 'Content-Type': 'text/html' },
      }),
  );
  await assert.rejects(
    securityRequest('/settings/security/passkeys'),
    /session expired/,
  );
});

test('admin passkey creation and login use only admin endpoints and navigate to the console', async (t) => {
  const credential = {
    rawId: bytes([2]),
    response: {
      clientDataJSON: bytes([3]),
      attestationObject: bytes([4]),
      authenticatorData: bytes([4]),
      signature: bytes([5]),
      userHandle: bytes([6]),
    },
  };
  const locations = globals(t, {
    create: async () => credential,
    get: async () => credential,
  });
  const calls = [];
  t.mock.method(globalThis, 'fetch', async (url) => {
    calls.push(url);
    if (url.endsWith('/options'))
      return json({ publicKey: { challenge: 'AQ', user: { id: 'Ag' } } });
    return json(
      url.includes('/settings/')
        ? { passkey: summary }
        : { redirect: '/admin' },
    );
  });
  await createPasskey('Device', 'admin');
  await signInWithPasskey('admin');
  assert.deepEqual(calls, [
    '/admin/settings/security/passkeys/options',
    '/admin/settings/security/passkeys',
    '/admin/login/passkey/options',
    '/admin/login/passkey',
  ]);
  assert.deepEqual(locations, ['/admin']);
});

test('multipart avatar upload preserves browser boundaries and CSRF protection', async (t) => {
  globals(t);
  const form = new FormData();
  form.append('file', new Blob(['image'], { type: 'image/png' }), 'avatar.png');
  t.mock.method(globalThis, 'fetch', async (url, options) => {
    assert.equal(url, '/admin/settings/avatar');
    assert.equal(options.body, form);
    assert.equal(options.headers['Content-Type'], undefined);
    assert.equal(options.headers['X-XSRF-TOKEN'], 'encoded+token');
    return json({ avatar_url: '/admin/settings/avatar?v=new' });
  });
  assert.equal(
    (await securityRequest('/admin/settings/avatar', form)).avatar_url,
    '/admin/settings/avatar?v=new',
  );
});
