<script setup lang="ts">
import { computed, useId } from 'vue';
import {
  NConfigProvider,
  NSelect,
  darkTheme,
  unstableSelectRtl as selectRtl,
  enUS,
  deDE,
  jaJP,
  koKR,
  esES,
  arDZ,
  frFR,
  ptBR,
  idID,
  hiIN,
  viVN,
  nlNL,
  plPL,
  trTR,
  itIT,
  nbNO,
  filPH,
  zhCN,
  type GlobalThemeOverrides,
} from 'naive-ui';
import { useInterface } from './interface';

withDefaults(
  defineProps<{
    modelValue?: string;
    options: { label: string; value: string; disabled?: boolean }[];
    label: string;
    disabled?: boolean;
    compact?: boolean;
    width?: string;
  }>(),
  {
    modelValue: '',
    disabled: false,
    compact: false,
    width: '100%',
  },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const { theme, locale } = useInterface();
const componentLocales = {
  en: enUS,
  de: deDE,
  ja: jaJP,
  ko: koKR,
  es: esES,
  ar: arDZ,
  fr: frFR,
  pt: ptBR,
  id: idID,
  hi: hiIN,
  vi: viVN,
  nl: nlNL,
  pl: plPL,
  tr: trTR,
  it: itIT,
  no: nbNO,
  fil: filPH,
  zh: zhCN,
};
const componentLocale = computed(
  () => componentLocales[locale.value as keyof typeof componentLocales] ?? enUS,
);
const inputId = useId();
const overrides = computed<GlobalThemeOverrides>(() => ({
  common: {
    primaryColor: theme.value === 'dark' ? '#a3ef51' : '#467d1e',
    primaryColorHover: theme.value === 'dark' ? '#b4f674' : '#558e2b',
    primaryColorPressed: theme.value === 'dark' ? '#8fd33f' : '#356415',
    primaryColorSuppl: theme.value === 'dark' ? '#a3ef51' : '#467d1e',
    borderRadius: '10px',
    heightMedium: '44px',
    fontFamily: 'inherit',
  },
  Select: {
    peers: {
      InternalSelection: {
        color: theme.value === 'dark' ? '#171920' : '#ffffff',
        textColor: theme.value === 'dark' ? '#f2f3f7' : '#1a1d27',
        border: `1px solid ${theme.value === 'dark' ? '#292c37' : '#e0e3eb'}`,
      },
      InternalSelectMenu: {
        color: theme.value === 'dark' ? '#171920' : '#ffffff',
      },
    },
  },
}));

function update(value: string | number | (string | number)[] | null) {
  if (typeof value === 'string') {
    emit('update:modelValue', value);
  }
}
</script>

<template>
  <div class="user-select" :style="{ width }">
    <NConfigProvider
      abstract
      :theme="theme === 'dark' ? darkTheme : null"
      :theme-overrides="overrides"
      :locale="componentLocale"
      :rtl="locale === 'ar' ? [selectRtl] : []"
    >
      <NSelect
        :value="modelValue"
        :options="options"
        :disabled="disabled"
        :size="compact ? 'small' : 'medium'"
        :input-props="{ id: inputId, 'aria-label': label }"
        :aria-label="label"
        :placeholder="label"
        filterable
        @update:value="update"
      />
    </NConfigProvider>
  </div>
</template>

<style scoped>
.user-select {
  display: inline-block;
  max-width: 100%;
  min-width: 0;
  vertical-align: middle;
  text-align: start;
  font-weight: 400;
}
.user-select :deep(.n-base-selection-input) {
  background: transparent;
  border: 0;
  padding: 0;
  outline: none;
  box-shadow: none;
}
</style>
