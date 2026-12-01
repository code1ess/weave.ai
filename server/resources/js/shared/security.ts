export type SecurityScope = 'user' | 'admin';

export interface PasskeySummary {
  id: number;
  name: string;
  created_at: string;
  last_used_at: string | null;
}

export interface SecuritySettings {
  otp_bound: boolean;
  recovery_codes_remaining: number;
  passkeys: PasskeySummary[];
}

export async function securityRequest<T>(
  url: string,
  data: unknown = {},
  method = 'POST',
): Promise<T> {
  const multipart = data instanceof FormData;
  const token = decodeURIComponent(
    document.cookie
      .split('; ')
      .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
      ?.slice(11) ?? '',
  );
  const response = await fetch(url, {
    method,
    credentials: 'same-origin',
    headers: {
      Accept: 'application/json',
      ...(!multipart ? { 'Content-Type': 'application/json' } : {}),
      'X-XSRF-TOKEN': token,
    },
    body: multipart ? data : JSON.stringify(data),
  });
  if (
    [401, 419].includes(response.status) ||
    !response.headers.get('Content-Type')?.includes('application/json')
  ) {
    throw new Error('Your session expired. Refresh the page and try again.');
  }
  const result = await response.json();
  if (!response.ok) {
    const errors = result.errors as Record<string, string[]> | undefined;
    throw new Error(
      errors
        ? (Object.values(errors)[0]?.[0] ?? result.message)
        : (result.message ?? 'The request failed. Please try again.'),
    );
  }
  return result as T;
}

export function decodeBase64Url(value: string): Uint8Array<ArrayBuffer> {
  const binary = atob(
    value.replaceAll('-', '+').replaceAll('_', '/') +
      '='.repeat((4 - (value.length % 4)) % 4),
  );
  return Uint8Array.from(binary, (character) => character.charCodeAt(0));
}

export function encodeBase64Url(value: ArrayBuffer): string {
  return btoa(
    Array.from(new Uint8Array(value), (byte) => String.fromCharCode(byte)).join(
      '',
    ),
  )
    .replaceAll('+', '-')
    .replaceAll('/', '_')
    .replace(/=+$/, '');
}

function requirePasskeySupport() {
  if (
    !window.isSecureContext ||
    !window.PublicKeyCredential ||
    !navigator.credentials
  ) {
    throw new Error('Passkeys require HTTPS and a supported browser.');
  }
}

interface CredentialDescriptorJson {
  id: string;
  type: 'public-key';
  transports?: AuthenticatorTransport[];
}

type CreationJson = Omit<
  PublicKeyCredentialCreationOptions,
  'challenge' | 'user' | 'excludeCredentials'
> & {
  challenge: string;
  user: Omit<PublicKeyCredentialUserEntity, 'id'> & { id: string };
  excludeCredentials?: CredentialDescriptorJson[];
};
type RequestJson = Omit<
  PublicKeyCredentialRequestOptions,
  'challenge' | 'allowCredentials'
> & {
  challenge: string;
  allowCredentials?: CredentialDescriptorJson[];
};

export async function createPasskey(
  name: string,
  scope: SecurityScope = 'user',
): Promise<PasskeySummary> {
  requirePasskeySupport();
  const { publicKey } = await securityRequest<{ publicKey: CreationJson }>(
    `${scope === 'admin' ? '/admin' : ''}/settings/security/passkeys/options`,
  );
  const credential = (await navigator.credentials.create({
    publicKey: {
      ...publicKey,
      challenge: decodeBase64Url(publicKey.challenge),
      user: { ...publicKey.user, id: decodeBase64Url(publicKey.user.id) },
      excludeCredentials: publicKey.excludeCredentials?.map((item) => ({
        ...item,
        id: decodeBase64Url(item.id),
      })),
    },
  })) as PublicKeyCredential | null;
  if (!credential) {
    throw new Error('Passkey request was cancelled or timed out.');
  }
  const response = credential.response as AuthenticatorAttestationResponse;
  const result = await securityRequest<{ passkey: PasskeySummary }>(
    `${scope === 'admin' ? '/admin' : ''}/settings/security/passkeys`,
    {
      name,
      id: encodeBase64Url(credential.rawId),
      clientDataJSON: encodeBase64Url(response.clientDataJSON),
      attestationObject: encodeBase64Url(response.attestationObject),
      transports: response.getTransports?.() ?? [],
    },
  );
  return result.passkey;
}

export async function signInWithPasskey(
  scope: SecurityScope = 'user',
): Promise<void> {
  requirePasskeySupport();
  const { publicKey } = await securityRequest<{ publicKey: RequestJson }>(
    `${scope === 'admin' ? '/admin' : ''}/login/passkey/options`,
  );
  const credential = (await navigator.credentials.get({
    publicKey: {
      ...publicKey,
      challenge: decodeBase64Url(publicKey.challenge),
      allowCredentials: publicKey.allowCredentials?.map((item) => ({
        ...item,
        id: decodeBase64Url(item.id),
      })),
    },
  })) as PublicKeyCredential | null;
  if (!credential) {
    throw new Error('Passkey request was cancelled or timed out.');
  }
  const response = credential.response as AuthenticatorAssertionResponse;
  await securityRequest(`${scope === 'admin' ? '/admin' : ''}/login/passkey`, {
    id: encodeBase64Url(credential.rawId),
    clientDataJSON: encodeBase64Url(response.clientDataJSON),
    authenticatorData: encodeBase64Url(response.authenticatorData),
    signature: encodeBase64Url(response.signature),
    userHandle: response.userHandle ? encodeBase64Url(response.userHandle) : '',
  });
  window.location.assign(scope === 'admin' ? '/admin' : '/');
}

export function securityError(error: unknown): string {
  if (
    error instanceof DOMException &&
    ['NotAllowedError', 'AbortError'].includes(error.name)
  ) {
    return 'Passkey request was cancelled or timed out.';
  }
  return error instanceof Error
    ? error.message
    : 'The request failed. Please try again.';
}
