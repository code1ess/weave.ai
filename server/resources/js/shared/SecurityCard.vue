<script setup lang="ts">
import { useId } from 'vue';
import type { SecuritySettings } from './security';
import { useSecuritySettings } from './useSecuritySettings';
const props = defineProps<{ security: SecuritySettings }>();
const keyNameId = useId();
const {
  bound,
  keys,
  recoveryRemaining,
  secret,
  qr,
  code,
  recoveryCodes,
  busy,
  error,
  message,
  disableOpen,
  disableCode,
  keyName,
  startOtp,
  confirmOtp,
  copy,
  disableOtp,
  addPasskey,
  removePasskey,
  t,
  formatDate,
} = useSecuritySettings(() => props.security);
</script>
<template>
  <section class="rounded-3xl bg-white p-8">
    <h2 class="mb-6 text-xl">{{ t('Security') }}</h2>
    <p v-if="error" role="alert" class="mb-4 text-red-700">{{ error }}</p>
    <p v-if="message" role="status" class="mb-4 text-green-700">
      {{ message }}
    </p>
    <div class="grid gap-8 lg:grid-cols-2">
      <div>
        <h3 class="mb-3 font-semibold">{{ t('Authenticator (OTP)') }}</h3>
        <template v-if="bound">
          <p class="mb-3 text-green-700" role="status">{{ t('Bound') }}</p>
          <p class="mb-3 text-sm text-stone-500">
            {{
              t(
                'Use your password and a 6-digit authenticator code to sign in.',
              )
            }}
          </p>
          <div v-if="recoveryCodes.length" class="mb-4 rounded-xl border p-4">
            <h4 class="mb-2 font-semibold">{{ t('Recovery codes') }}</h4>
            <p class="mb-3 text-sm">
              {{
                t(
                  'Save these codes now. Each works once in place of an OTP code. They will not be shown again.',
                )
              }}
            </p>
            <pre class="mb-3 overflow-x-auto text-sm select-all">{{
              recoveryCodes.join('\n')
            }}</pre>
            <button
              type="button"
              class="text-sm underline"
              @click="copy(recoveryCodes.join('\n'))"
            >
              {{ t('Copy recovery codes') }}
            </button>
          </div>
          <p class="mb-4 text-sm text-stone-500">
            {{
              t('Recovery codes remaining: {count}', {
                count: recoveryRemaining,
              })
            }}
          </p>
          <button
            v-if="!disableOpen"
            type="button"
            class="text-sm underline"
            :disabled="busy"
            @click="disableOpen = true"
          >
            {{ t('Disable OTP') }}
          </button>
          <form v-else class="space-y-3" @submit.prevent="disableOtp">
            <label class="block"
              >{{ t('Authenticator or recovery code')
              }}<input
                v-model="disableCode"
                autocomplete="one-time-code"
                maxlength="40"
                required
                :disabled="busy"
                class="mt-2 w-full rounded-lg border p-3"
            /></label>
            <button
              class="rounded-full bg-stone-900 px-5 py-3 text-white"
              :disabled="busy"
            >
              {{ t('Confirm disabling OTP') }}
            </button>
          </form>
        </template>
        <template v-else-if="secret">
          <p class="mb-4 text-sm">
            {{
              t(
                'Scan the QR code in Google Authenticator, or enter the setup key manually.',
              )
            }}
          </p>
          <img
            :src="qr"
            :alt="t('Authenticator setup QR code')"
            width="220"
            height="220"
            class="mb-4 rounded-xl bg-white p-3"
          />
          <label class="block text-sm"
            >{{ t('Setup key')
            }}<input
              :value="secret"
              readonly
              class="mt-2 w-full rounded-lg border p-3 font-mono"
          /></label>
          <button
            type="button"
            class="my-3 text-sm underline"
            @click="copy(secret)"
          >
            {{ t('Copy key') }}
          </button>
          <form class="space-y-3" @submit.prevent="confirmOtp">
            <label class="block"
              >{{ t('6-digit verification code')
              }}<input
                v-model="code"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                pattern="[0-9]{6}"
                :disabled="busy"
                class="mt-2 w-full rounded-lg border p-3 tracking-widest"
            /></label>
            <p class="text-sm text-stone-500">
              {{ t('Verification starts automatically after six digits.') }}
            </p>
            <button
              class="rounded-full bg-stone-900 px-5 py-3 text-white"
              :disabled="busy || code.length !== 6"
            >
              {{ t('Verify code') }}
            </button>
          </form>
          <button
            type="button"
            class="mt-3 text-sm underline"
            :disabled="busy"
            @click="startOtp"
          >
            {{ t('Start again') }}
          </button>
        </template>
        <button
          v-else
          type="button"
          class="rounded-full bg-stone-900 px-6 py-3 text-white"
          :disabled="busy"
          @click="startOtp"
        >
          {{ t('Enable OTP') }}
        </button>
      </div>
      <div>
        <h3 class="mb-3 font-semibold">Passkeys</h3>
        <p class="mb-4 text-sm text-stone-500">
          {{
            t(
              'Create a passkey using your device or password manager. No separate verification is needed after saving.',
            )
          }}
        </p>
        <ul v-if="keys.length" class="mb-5 overflow-hidden rounded-xl border">
          <li
            v-for="key in keys"
            :key="key.id"
            class="flex items-center justify-between gap-4 border-b p-3 last:border-b-0"
          >
            <p class="min-w-0 flex-1 break-words font-medium">{{ key.name }}</p>
            <div
              class="flex shrink-0 flex-col items-end gap-2 sm:flex-row sm:items-center sm:gap-4"
            >
              <time :datetime="key.created_at" class="text-xs text-stone-500">
                {{ formatDate(key.created_at) }}
              </time>
              <button
                type="button"
                class="text-sm underline"
                :aria-label="t('Remove passkey: {name}', { name: key.name })"
                :disabled="busy"
                @click="removePasskey(key.id)"
              >
                {{ t('Remove') }}
              </button>
            </div>
          </li>
        </ul>
        <form @submit.prevent="addPasskey">
          <label :for="keyNameId" class="block text-sm">{{
            t('Passkey name (optional)')
          }}</label>
          <div
            class="passkey-name-field mt-2 flex items-center rounded-lg border bg-white focus-within:ring-2 focus-within:ring-[var(--accent)]"
          >
            <input
              :id="keyNameId"
              v-model="keyName"
              maxlength="100"
              :disabled="busy || keys.length >= 10"
              class="min-w-0 flex-1 rounded-s-lg border-0 bg-transparent p-3 text-sm"
            />
            <button
              type="submit"
              class="m-1 shrink-0 rounded-md bg-stone-900 px-3 py-2 text-sm whitespace-nowrap text-white"
              :disabled="busy || keys.length >= 10"
            >
              {{ t('Create Passkey') }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </section>
</template>

<style scoped>
.passkey-name-field input:focus-visible {
  outline: none;
}
</style>
