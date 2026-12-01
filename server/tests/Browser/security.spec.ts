import { test, expect } from '@playwright/test';
import { createHmac } from 'node:crypto';

function otp(secret: string) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const character of secret) {
    bits += alphabet.indexOf(character).toString(2).padStart(5, '0');
  }
  const key = Buffer.from(
    bits.match(/.{8}/g)!.map((value) => parseInt(value, 2)),
  );
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const digest = createHmac('sha1', key).update(counter).digest();
  const offset = digest[digest.length - 1] & 15;
  return ((digest.readUInt32BE(offset) & 0x7fffffff) % 1000000)
    .toString()
    .padStart(6, '0');
}

test('optional OTP binding and independent passkey authentication', async ({
  page,
  context,
}) => {
  const origin = 'http://localhost:8138';
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  const cdp = await context.newCDPSession(page);
  await cdp.send('WebAuthn.enable');
  await cdp.send('WebAuthn.addVirtualAuthenticator', {
    options: {
      protocol: 'ctap2',
      transport: 'internal',
      hasResidentKey: true,
      hasUserVerification: true,
      isUserVerified: true,
      automaticPresenceSimulation: true,
    },
  });

  await page.goto(`${origin}/login`);
  await page
    .getByRole('button', { name: 'Create an account', exact: true })
    .click();
  await page.getByLabel('Name', { exact: true }).fill('Security Browser User');
  await page
    .getByLabel('Email', { exact: true })
    .fill('security-browser@example.test');
  await page
    .getByLabel('Password', { exact: true })
    .fill('Security-browser-password-123');
  await page
    .getByLabel('Confirm password', { exact: true })
    .fill('Security-browser-password-123');
  await page.getByRole('button', { name: 'Sign up', exact: true }).click();
  await expect(page.locator('.user-avatar')).toBeVisible();
  await page.goto(`${origin}/settings`);
  await page.getByRole('button', { name: 'Enable OTP', exact: true }).click();
  const secret = await page
    .getByLabel('Setup key', { exact: true })
    .inputValue();
  await expect(page.getByAltText('Authenticator setup QR code')).toBeVisible();
  await page
    .getByLabel('6-digit verification code', { exact: true })
    .fill(otp(secret));
  await expect(page.getByText('Bound', { exact: true })).toBeVisible();
  const recoveryCode = (await page.locator('pre').innerText()).split('\n')[0];
  await expect(page.getByLabel('Setup key', { exact: true })).toHaveCount(0);
  await page
    .getByLabel('Passkey name (optional)', { exact: true })
    .fill('Browser passkey');
  await page
    .getByRole('button', { name: 'Create Passkey', exact: true })
    .click();
  await expect(page.getByText('Passkey saved.', { exact: true })).toBeVisible();

  await page.getByRole('button', { name: 'User menu', exact: true }).click();
  await page.getByRole('menuitem', { name: 'Sign out', exact: true }).click();
  await page.goto(`${origin}/login`);
  await page
    .getByLabel('Email', { exact: true })
    .fill('security-browser@example.test');
  await page
    .getByLabel('Password', { exact: true })
    .fill('Security-browser-password-123');
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await expect(
    page.getByRole('heading', { name: 'Two-step verification', exact: true }),
  ).toBeVisible();
  await expect(page.locator('.user-avatar')).toHaveCount(0);
  await page
    .getByRole('button', { name: 'Use a recovery code', exact: true })
    .click();
  await page.getByLabel('Recovery code', { exact: true }).fill(recoveryCode);
  await page
    .getByRole('button', { name: 'Verify and sign in', exact: true })
    .click();
  await expect(page.locator('.user-avatar')).toBeVisible();

  await page.getByRole('button', { name: 'User menu', exact: true }).click();
  await page.getByRole('menuitem', { name: 'Sign out', exact: true }).click();
  await page.goto(`${origin}/login`);
  await page
    .getByRole('button', { name: 'Sign in with Passkey', exact: true })
    .click();
  await expect(page.locator('.user-avatar')).toBeVisible();
  await expect(page).toHaveURL(`${origin}/`);
  expect(errors).toEqual([]);
});
