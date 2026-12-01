<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import {
  NCard,
  NInput,
  NButton,
  NFormItem,
  NAlert,
  NAvatar,
  NText,
} from 'naive-ui';
import { useInterface } from '../../shared/interface';
import { useSecuritySettings } from '../../shared/useSecuritySettings';
import {
  securityError,
  securityRequest,
  type SecuritySettings,
} from '../../shared/security';

const props = defineProps<{
  profile: { name: string; email: string; avatar_url: string | null };
  security: SecuritySettings;
}>();
const { t } = useInterface();
const profile = useForm({
  name: props.profile.name,
  email: props.profile.email,
});
const avatarUrl = ref(props.profile.avatar_url);
const avatarBusy = ref(false);
const avatarError = ref('');
const avatarSaved = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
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
  formatDate,
} = useSecuritySettings(() => props.security, 'admin');
watch(
  () => props.profile.avatar_url,
  (value) => {
    avatarUrl.value = value;
  },
);

async function uploadAvatar(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file || avatarBusy.value) {
    return;
  }
  avatarBusy.value = true;
  avatarError.value = '';
  avatarSaved.value = false;
  const body = new FormData();
  body.append('file', file);
  try {
    const result = await securityRequest<{ avatar_url: string }>(
      '/admin/settings/avatar',
      body,
    );
    avatarUrl.value = result.avatar_url;
    avatarSaved.value = true;
    router.reload({ only: ['admin'] });
  } catch (failure) {
    avatarError.value = t(securityError(failure));
  } finally {
    avatarBusy.value = false;
    input.value = '';
  }
}
</script>

<template>
  <Head :title="t('个人设置')" />
  <h1>{{ t('个人设置') }}</h1>
  <div class="admin-settings-grid">
    <NCard :title="t('个人资料')">
      <div class="admin-avatar-editor">
        <NAvatar :src="avatarUrl ?? undefined" :size="72" round>{{
          profile.name.slice(0, 1).toUpperCase()
        }}</NAvatar>
        <div>
          <NButton
            :loading="avatarBusy"
            :disabled="avatarBusy"
            @click="fileInput?.click()"
            >{{ t('修改头像') }}</NButton
          >
          <p><NText depth="3">JPG / PNG / WebP · 10 MB</NText></p>
          <input
            ref="fileInput"
            hidden
            type="file"
            accept="image/jpeg,image/png,image/webp"
            :disabled="avatarBusy"
            :aria-label="t('修改头像')"
            @change="uploadAvatar"
          />
        </div>
      </div>
      <NAlert v-if="avatarError" type="error">{{ avatarError }}</NAlert>
      <NAlert v-if="avatarSaved" type="success">{{ t('头像已更新。') }}</NAlert>
      <form
        @submit.prevent="
          profile.put('/admin/settings', { preserveScroll: true })
        "
      >
        <NFormItem
          :label="t('昵称')"
          for="admin-profile-name"
          :feedback="profile.errors.name"
          :validation-status="profile.errors.name ? 'error' : undefined"
        >
          <NInput
            v-model:value="profile.name"
            :maxlength="100"
            :input-props="{
              id: 'admin-profile-name',
              autocomplete: 'nickname',
              required: true,
            }"
          />
        </NFormItem>
        <NFormItem
          :label="t('邮箱')"
          for="admin-profile-email"
          :feedback="profile.errors.email"
          :validation-status="profile.errors.email ? 'error' : undefined"
        >
          <NInput
            v-model:value="profile.email"
            :input-props="{
              id: 'admin-profile-email',
              type: 'email',
              autocomplete: 'email',
              required: true,
            }"
          />
        </NFormItem>
        <NAlert v-if="profile.recentlySuccessful" type="success">{{
          t('资料已保存。')
        }}</NAlert>
        <NButton
          attr-type="submit"
          type="primary"
          :loading="profile.processing"
          :disabled="profile.processing || avatarBusy"
          >{{ t('保存资料') }}</NButton
        >
      </form>
    </NCard>
    <NCard :title="t('Security')">
      <NAlert v-if="error" type="error">{{ error }}</NAlert>
      <NAlert v-if="message" type="success">{{ message }}</NAlert>
      <div class="admin-security-grid">
        <section>
          <h2>{{ t('Authenticator (OTP)') }}</h2>
          <template v-if="bound">
            <p>
              <NText type="success">{{ t('Bound') }}</NText>
            </p>
            <p>
              <NText depth="3">{{
                t(
                  'Use your password and a 6-digit authenticator code to sign in.',
                )
              }}</NText>
            </p>
            <div v-if="recoveryCodes.length" class="admin-recovery-codes">
              <h3>{{ t('Recovery codes') }}</h3>
              <p>
                {{
                  t(
                    'Save these codes now. Each works once in place of an OTP code. They will not be shown again.',
                  )
                }}
              </p>
              <pre>{{ recoveryCodes.join('\n') }}</pre>
              <NButton @click="copy(recoveryCodes.join('\n'))">{{
                t('Copy recovery codes')
              }}</NButton>
            </div>
            <p>
              <NText depth="3">{{
                t('Recovery codes remaining: {count}', {
                  count: recoveryRemaining,
                })
              }}</NText>
            </p>
            <NButton
              v-if="!disableOpen"
              :disabled="busy"
              @click="disableOpen = true"
              >{{ t('Disable OTP') }}</NButton
            >
            <form v-else @submit.prevent="disableOtp">
              <NFormItem :label="t('Authenticator or recovery code')"
                ><NInput
                  v-model:value="disableCode"
                  :maxlength="40"
                  :disabled="busy"
                  :input-props="{
                    'aria-label': t('Authenticator or recovery code'),
                    autocomplete: 'one-time-code',
                  }"
              /></NFormItem>
              <NButton attr-type="submit" type="warning" :loading="busy">{{
                t('Confirm disabling OTP')
              }}</NButton>
            </form>
          </template>
          <template v-else-if="secret">
            <p>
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
              class="admin-otp-qr"
            />
            <NFormItem :label="t('Setup key')"
              ><NInput
                :value="secret"
                readonly
                :input-props="{ 'aria-label': t('Setup key') }"
                ><template #suffix
                  ><NButton text @click="copy(secret)">{{
                    t('Copy key')
                  }}</NButton></template
                ></NInput
              ></NFormItem
            >
            <form @submit.prevent="confirmOtp">
              <NFormItem :label="t('6-digit verification code')"
                ><NInput
                  v-model:value="code"
                  :maxlength="6"
                  :disabled="busy"
                  :input-props="{
                    'aria-label': t('6-digit verification code'),
                    inputmode: 'numeric',
                    autocomplete: 'one-time-code',
                  }"
              /></NFormItem>
              <p>
                <NText depth="3">{{
                  t('Verification starts automatically after six digits.')
                }}</NText>
              </p>
              <NButton
                attr-type="submit"
                type="primary"
                :disabled="busy || code.length !== 6"
                :loading="busy"
                >{{ t('Verify code') }}</NButton
              >
              <NButton text :disabled="busy" @click="startOtp">{{
                t('Start again')
              }}</NButton>
            </form>
          </template>
          <NButton
            v-else
            type="primary"
            :loading="busy"
            :disabled="busy"
            @click="startOtp"
            >{{ t('Enable OTP') }}</NButton
          >
        </section>
        <section>
          <h2>Passkeys</h2>
          <p>
            <NText depth="3">{{
              t(
                'Create a passkey using your device or password manager. No separate verification is needed after saving.',
              )
            }}</NText>
          </p>
          <ul v-if="keys.length" class="admin-passkey-list">
            <li v-for="key in keys" :key="key.id">
              <span class="admin-passkey-name">{{ key.name }}</span>
              <div class="admin-passkey-meta">
                <time :datetime="key.created_at">{{
                  formatDate(key.created_at)
                }}</time
                ><NButton
                  text
                  type="error"
                  :disabled="busy"
                  :aria-label="t('Remove passkey: {name}', { name: key.name })"
                  @click="removePasskey(key.id)"
                  >{{ t('Remove') }}</NButton
                >
              </div>
            </li>
          </ul>
          <form @submit.prevent="addPasskey">
            <NFormItem :label="t('Passkey name (optional)')"
              ><NInput
                v-model:value="keyName"
                :maxlength="100"
                :disabled="busy || keys.length >= 10"
                :input-props="{ 'aria-label': t('Passkey name (optional)') }"
                ><template #suffix
                  ><NButton
                    attr-type="submit"
                    type="primary"
                    size="small"
                    :loading="busy"
                    :disabled="busy || keys.length >= 10"
                    >{{ t('Create Passkey') }}</NButton
                  ></template
                ></NInput
              ></NFormItem
            >
          </form>
        </section>
      </div>
    </NCard>
  </div>
</template>

<style scoped>
.admin-settings-grid {
  display: grid;
  grid-template-columns: minmax(280px, 360px) minmax(0, 1fr);
  gap: 20px;
  align-items: start;
}
.admin-avatar-editor {
  display: flex;
  align-items: center;
  gap: 18px;
  margin-bottom: 24px;
}
.admin-security-grid {
  display: grid;
  gap: 28px;
}
h2 {
  font-size: 16px;
  margin: 0 0 16px;
}
h3 {
  font-size: 14px;
}
.admin-otp-qr {
  max-width: 100%;
  background: #fff;
  padding: 8px;
  border: 1px solid #eef0f5;
  border-radius: 10px;
  margin-bottom: 16px;
}
.admin-recovery-codes {
  padding: 16px;
  border: 1px solid #eef0f5;
  border-radius: 10px;
}
pre {
  overflow: auto;
  user-select: all;
}
.admin-passkey-list {
  list-style: none;
  padding: 0;
  border: 1px solid #eef0f5;
  border-radius: 8px;
}
.admin-passkey-list li {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  padding: 12px;
  border-bottom: 1px solid #eef0f5;
}
.admin-passkey-list li:last-child {
  border-bottom: 0;
}
.admin-passkey-name {
  min-width: 0;
  overflow-wrap: anywhere;
}
.admin-passkey-meta {
  display: flex;
  align-items: center;
  flex-shrink: 0;
  gap: 12px;
}
time {
  font-size: 12px;
  color: #8b90a1;
}
.n-alert {
  margin-bottom: 16px;
}
@media (max-width: 1000px) {
  .admin-settings-grid {
    grid-template-columns: minmax(0, 1fr);
  }
}
@media (max-width: 600px) {
  .admin-passkey-meta {
    flex-direction: column;
    align-items: end;
    gap: 4px;
  }
}
</style>
