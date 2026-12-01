<script setup lang="ts">
import { useInterface } from '../../shared/interface';

import { Head, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { signInWithPasskey, securityError } from '../../shared/security';
import { NCard, NInput, NButton, NFormItem, NAlert } from 'naive-ui';

const { t } = useInterface();
const props = withDefaults(defineProps<{ otpRequired?: boolean }>(), {
  otpRequired: false,
});
const otp = useForm({ code: '' });
const recoveryMode = ref(false);
const passkeyBusy = ref(false);
const passkeyError = ref('');

function verifyOtp() {
  if (otp.processing || passkeyBusy.value) {
    return;
  }
  otp.post('/admin/login/otp');
}

watch(
  () => otp.code,
  (value) => {
    if (!props.otpRequired || recoveryMode.value) {
      return;
    }
    const digits = value.replace(/\D/g, '').slice(0, 6);
    if (digits !== value) {
      otp.code = digits;
      return;
    }
    if (digits.length === 6) {
      verifyOtp();
    }
  },
);

async function passkeyLogin() {
  if (passkeyBusy.value) {
    return;
  }
  passkeyBusy.value = true;
  passkeyError.value = '';
  try {
    await signInWithPasskey('admin');
  } catch (failure) {
    passkeyError.value = t(securityError(failure));
  } finally {
    passkeyBusy.value = false;
  }
}

const form = useForm({ email: '', password: '' });

function submit() {
  if (form.processing || passkeyBusy.value) {
    return;
  }
  form.post('/admin/login', { onFinish: () => form.reset('password') });
}
</script>
<template>
  <Head :title="t('管理员登录')" /><NCard
    :title="t('管理员登录')"
    class="admin-login-card"
    :bordered="false"
    ><p class="admin-login-intro">{{ t('登录以管理您的创作平台') }}</p>
    <form v-if="otpRequired" @submit.prevent="verifyOtp">
      <p>
        {{
          t(
            'Your password is correct. Enter your authenticator code to finish signing in.',
          )
        }}
      </p>
      <NFormItem
        :label="
          recoveryMode ? t('Recovery code') : t('6-digit verification code')
        "
        ><NInput
          v-model:value="otp.code"
          :maxlength="recoveryMode ? 40 : 6"
          :disabled="otp.processing || passkeyBusy"
          :input-props="{
            'aria-label': recoveryMode
              ? t('Recovery code')
              : t('6-digit verification code'),
            inputmode: recoveryMode ? 'text' : 'numeric',
            autocomplete: 'one-time-code',
          }"
      /></NFormItem>
      <NAlert v-for="error in otp.errors" :key="error" type="error">{{
        error
      }}</NAlert>
      <NButton
        attr-type="submit"
        type="primary"
        block
        :loading="otp.processing"
        :disabled="otp.processing || passkeyBusy"
        >{{ t('Verify and sign in') }}</NButton
      >
      <div class="admin-login-alternatives">
        <NButton
          text
          :disabled="otp.processing || passkeyBusy"
          @click="
            recoveryMode = !recoveryMode;
            otp.reset();
            otp.clearErrors();
          "
          >{{
            recoveryMode
              ? t('Use authenticator code')
              : t('Use a recovery code')
          }}</NButton
        >
        <NButton
          text
          :disabled="otp.processing || passkeyBusy"
          @click="otp.delete('/admin/login/otp')"
          >{{ t('Back to password sign-in') }}</NButton
        >
      </div>
    </form>
    <form v-else @submit.prevent="submit">
      <NFormItem :label="t('邮箱')"
        ><NInput
          v-model:value="form.email"
          :placeholder="t('管理员邮箱')"
          :input-props="{
            type: 'email',
            autocomplete: 'username',
            required: true,
          }" /></NFormItem
      ><NFormItem :label="t('密码')"
        ><NInput
          v-model:value="form.password"
          type="password"
          :input-props="{
            autocomplete: 'current-password',
            required: true,
          }" /></NFormItem
      ><NAlert v-for="error in form.errors" :key="error" type="error">{{
        error
      }}</NAlert
      ><NButton
        attr-type="submit"
        type="primary"
        size="large"
        block
        :loading="form.processing"
        :disabled="form.processing || passkeyBusy"
        >{{ t('登录后台') }}</NButton
      >
    </form>
    <NAlert v-if="passkeyError" type="error">{{ passkeyError }}</NAlert>
    <NButton
      class="admin-passkey-login"
      block
      :loading="passkeyBusy"
      :disabled="passkeyBusy || form.processing || otp.processing"
      @click="passkeyLogin"
      >{{ t('Sign in with Passkey') }}</NButton
    >
  </NCard>
</template>

<style scoped>
.admin-login-alternatives {
  display: grid;
  gap: 12px;
  margin-top: 18px;
}
.admin-passkey-login {
  margin-top: 16px;
}
.admin-login-card {
  width: min(420px, calc(100vw - 40px));
  box-shadow: 0 12px 60px #464d8f12;
  border-radius: 14px;
  padding: 12px;
}
.admin-login-intro {
  color: #9297a7;
  margin: -8px 0 28px;
  font-size: 13px;
}
.admin-login-card :deep(.n-card-header__main) {
  font-size: 22px;
  font-weight: 600;
}
.admin-login-card :deep(.n-alert) {
  margin-bottom: 16px;
}
</style>
