import { expect, type APIRequestContext } from '@playwright/test';

import { csrfHeaders } from './session';
import { totpCode } from './totp';

/** Creates a USER through the admin API and activates it, which logs `userApi` in with 2FA. */
export async function createActiveUser(adminApi: APIRequestContext, userApi: APIRequestContext) {
  const username = `e2e-member-${String(Date.now() % 1_000_000)}`;
  const created = await adminApi.post('/api/admin/users', {
    headers: csrfHeaders,
    data: { username, role: 'USER' },
  });
  expect(created.status(), await created.text()).toBe(201);
  const { activationToken } = (await created.json()) as { activationToken: string };

  const enrolled = await userApi.post('/api/auth/activation/password', {
    headers: csrfHeaders,
    data: { token: activationToken, password: 'Member-Password-123!' },
  });
  expect(enrolled.status(), await enrolled.text()).toBe(200);
  const { secret } = (await enrolled.json()) as { secret: string };

  const activated = await userApi.post('/api/auth/activation/totp', {
    headers: csrfHeaders,
    data: { token: activationToken, code: totpCode(secret) },
  });
  expect(activated.status(), await activated.text()).toBe(200);
  return username;
}
