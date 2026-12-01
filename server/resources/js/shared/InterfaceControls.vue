<script setup lang="ts">
import { useInterface } from './interface';
import UserSelect from './UserSelect.vue';
const { t, locale, locales, theme, setLocale, toggleTheme } = useInterface();
</script>
<template>
  <div class="interface-controls">
    <div class="interface-language">
      <span aria-hidden="true">◎</span>
      <UserSelect
        :model-value="locale"
        :label="t('语言')"
        :options="
          Object.entries(locales).map(([value, label]) => ({ value, label }))
        "
        compact
        width="135px"
        @update:model-value="setLocale"
      />
    </div>
    <button
      class="interface-theme"
      type="button"
      :aria-label="theme === 'dark' ? t('明亮主题') : t('深色主题')"
      :title="theme === 'dark' ? t('明亮主题') : t('深色主题')"
      @click="toggleTheme"
    >
      <span aria-hidden="true">{{ theme === 'dark' ? '☀' : '☾' }}</span>
    </button>
  </div>
</template>
<style>
.interface-controls {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
}
.interface-language {
  display: flex;
  align-items: center;
  gap: 5px;
}
.interface-theme {
  width: 36px;
  height: 36px;
  border: 1px solid var(--line, #555);
  border-radius: 10px;
  background: transparent;
  color: inherit;
  cursor: pointer;
  font-size: 19px;
}
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}
</style>
