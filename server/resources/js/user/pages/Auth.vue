<script setup lang="ts">
import { useInterface } from '../../shared/interface';

import { ref, watch } from 'vue';
import { securityError, signInWithPasskey } from '../../shared/security';
import { Head, useForm } from '@inertiajs/vue3';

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

  otp.post('/login/otp');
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
    await signInWithPasskey();
  } catch (error) {
    passkeyError.value = t(securityError(error));
  } finally {
    passkeyBusy.value = false;
  }
}

const register = ref(false);
const form = useForm({
  name: '',
  email: '',
  password: '',
  password_confirmation: '',
});

function submit() {
  if (form.processing || passkeyBusy.value) {
    return;
  }

  form.post(register.value ? '/register' : '/login', {
    onFinish: () => form.reset('password', 'password_confirmation'),
  });
}
</script>
<template>
  <Head :title="t('账号')" />
  <section class="mx-auto max-w-md rounded-3xl bg-white p-8">
    <h1 class="mb-8 text-3xl">
      {{
        otpRequired
          ? t('Two-step verification')
          : register
            ? t('开启创作之旅')
            : t('欢迎回来')
      }}
    </h1>
    <form v-if="otpRequired" class="space-y-5" @submit.prevent="verifyOtp">
      <p class="text-sm text-stone-500">
        {{
          t(
            'Your password is correct. Enter your authenticator code to finish signing in.',
          )
        }}
      </p>
      <label class="block"
        >{{
          recoveryMode ? t('Recovery code') : t('6-digit verification code')
        }}
        <input
          v-model="otp.code"
          :inputmode="recoveryMode ? 'text' : 'numeric'"
          :maxlength="recoveryMode ? 40 : 6"
          autocomplete="one-time-code"
          :disabled="otp.processing || passkeyBusy"
          required
          autofocus
          class="mt-2 w-full rounded-lg border p-3"
        />
      </label>
      <p
        v-for="error in otp.errors"
        :key="error"
        role="alert"
        class="text-sm text-red-700"
      >
        {{ error }}
      </p>
      <button
        :disabled="otp.processing || passkeyBusy"
        class="w-full rounded-full bg-stone-900 p-3 text-white"
      >
        {{ t('Verify and sign in') }}
      </button>
      <button
        type="button"
        class="text-sm underline"
        :disabled="otp.processing || passkeyBusy"
        @click="
          recoveryMode = !recoveryMode;
          otp.reset();
          otp.clearErrors();
        "
      >
        {{
          recoveryMode ? t('Use authenticator code') : t('Use a recovery code')
        }}
      </button>
      <button
        type="button"
        class="block text-sm underline"
        :disabled="otp.processing || passkeyBusy"
        @click="otp.delete('/login/otp')"
      >
        {{ t('Back to password sign-in') }}
      </button>
    </form>
    <form v-else class="space-y-5" @submit.prevent="submit">
      <label v-if="register" class="block"
        >{{ t('昵称')
        }}<input
          v-model="form.name"
          required
          maxlength="100"
          autocomplete="name"
          class="mt-2 w-full rounded-lg border p-3" /></label
      ><label class="block"
        >{{ t('邮箱')
        }}<input
          v-model="form.email"
          type="email"
          required
          autocomplete="email"
          class="mt-2 w-full rounded-lg border p-3" /></label
      ><label class="block"
        >{{ t('密码')
        }}<input
          v-model="form.password"
          type="password"
          required
          :minlength="register ? 12 : 1"
          :autocomplete="register ? 'new-password' : 'current-password'"
          class="mt-2 w-full rounded-lg border p-3" /></label
      ><label v-if="register" class="block"
        >{{ t('确认密码')
        }}<input
          v-model="form.password_confirmation"
          type="password"
          required
          autocomplete="new-password"
          class="mt-2 w-full rounded-lg border p-3"
      /></label>
      <p
        v-for="error in form.errors"
        :key="error"
        role="alert"
        class="text-sm text-red-700"
      >
        {{ error }}
      </p>
      <button
        :disabled="form.processing || passkeyBusy"
        class="w-full rounded-full bg-stone-900 p-3 text-white disabled:opacity-50"
      >
        {{ register ? t('注册') : t('登录') }}
      </button>
    </form>
    <p v-if="passkeyError" role="alert" class="mt-4 text-sm text-red-700">
      {{ passkeyError }}
    </p>
    <button
      v-if="!register"
      type="button"
      class="mt-4 w-full rounded-full border p-3"
      :disabled="passkeyBusy || form.processing || otp.processing"
      @click="passkeyLogin"
    >
      {{
        passkeyBusy ? t('Waiting for your passkey…') : t('Sign in with Passkey')
      }}
    </button>
    <button
      v-if="!otpRequired"
      class="mt-6 text-sm underline"
      @click="
        register = !register;
        form.clearErrors();
      "
    >
      {{ register ? t('已有账号？登录') : t('创建新账号') }}
    </button>
  </section>
</template>
