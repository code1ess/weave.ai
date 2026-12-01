import { ref, watch } from 'vue';
import { useInterface } from './interface';
import {
  createPasskey,
  securityError,
  securityRequest,
  type SecuritySettings,
  type SecurityScope,
} from './security';

export function useSecuritySettings(
  settings: () => SecuritySettings,
  scope: SecurityScope = 'user',
) {
  const { t, formatDate } = useInterface();
  const base = `${scope === 'admin' ? '/admin' : ''}/settings/security`;
  const bound = ref(settings().otp_bound);
  const keys = ref([...settings().passkeys]);
  const recoveryRemaining = ref(settings().recovery_codes_remaining);
  const secret = ref('');
  const qr = ref('');
  const code = ref('');
  const recoveryCodes = ref<string[]>([]);
  const busy = ref(false);
  const error = ref('');
  const message = ref('');
  const disableOpen = ref(false);
  const disableCode = ref('');
  const keyName = ref('');
  watch(settings, (value) => {
    bound.value = value.otp_bound;
    keys.value = [...value.passkeys];
    recoveryRemaining.value = value.recovery_codes_remaining;
  });

  async function action(callback: () => Promise<void>) {
    if (busy.value) {
      return;
    }

    busy.value = true;
    error.value = '';
    message.value = '';
    try {
      await callback();
    } catch (failure) {
      error.value = t(securityError(failure));
    } finally {
      busy.value = false;
    }
  }

  function startOtp() {
    void action(async () => {
      const setup = await securityRequest<{ secret: string; qr: string }>(
        `${base}/otp/start`,
      );
      secret.value = setup.secret;
      qr.value = setup.qr;
      code.value = '';
    });
  }

  function confirmOtp() {
    if (!/^[0-9]{6}$/.test(code.value)) {
      return;
    }

    void action(async () => {
      const result = await securityRequest<{ recovery_codes: string[] }>(
        `${base}/otp/confirm`,
        { code: code.value },
      );
      bound.value = true;
      recoveryCodes.value = result.recovery_codes;
      recoveryRemaining.value = result.recovery_codes.length;
      secret.value = '';
      qr.value = '';
      code.value = '';
    });
  }

  watch(code, (value) => {
    const digits = value.replace(/\D/g, '').slice(0, 6);
    if (digits !== value) {
      code.value = digits;
      return;
    }

    if (digits.length === 6) {
      confirmOtp();
    }
  });

  async function copy(value: string) {
    try {
      await navigator.clipboard.writeText(value);
      message.value = t('Copied.');
    } catch {
      error.value = t('Copy failed. Select and copy the text manually.');
    }
  }

  function disableOtp() {
    void action(async () => {
      await securityRequest(`${base}/otp/disable`, {
        code: disableCode.value,
      });
      bound.value = false;
      recoveryCodes.value = [];
      recoveryRemaining.value = 0;
      disableOpen.value = false;
      disableCode.value = '';
    });
  }

  function addPasskey() {
    void action(async () => {
      const key = await createPasskey(keyName.value.trim() || 'Passkey', scope);
      keys.value.unshift(key);
      keyName.value = '';
      message.value = t('Passkey saved.');
    });
  }

  function removePasskey(id: number) {
    void action(async () => {
      await securityRequest(`${base}/passkeys/${id}`, {}, 'DELETE');
      keys.value = keys.value.filter((key) => key.id !== id);
    });
  }
  return {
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
  };
}
