<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { NConfigProvider, NDropdown, darkTheme } from 'naive-ui';
import { useInterface } from '../shared/interface';
import InterfaceControls from '../shared/InterfaceControls.vue';

const { t, theme, locale } = useInterface();

const page = usePage<{ auth: { user: { name: string } | null } }>();
const menuOpen = ref(false);
const userMenuOpen = ref(false);
const signingOut = ref(false);
const userMenuOptions = computed(() => [
  { label: locale.value === 'en' ? 'Setting' : t('设置'), key: 'settings' },
  { label: t('退出'), key: 'logout', disabled: signingOut.value },
]);

function selectUserAction(key: string | number) {
  userMenuOpen.value = false;
  if (key === 'settings') {
    router.get('/settings');
    return;
  }
  if (key === 'logout' && !signingOut.value) {
    signingOut.value = true;
    router.post(
      '/logout',
      {},
      {
        onFinish: () => {
          signingOut.value = false;
        },
      },
    );
  }
}

const primary = [
  {
    href: '/',
    key: '发现',
    icon: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM16 8l-2.5 5.5L8 16l2.5-5.5L16 8Z',
  },
  {
    href: '/templates',
    key: '模板库',
    icon: 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
  },
  {
    href: '/works',
    key: '我的创作',
    icon: 'm14 5 5 5M9 15l11-11a2.1 2.1 0 0 0-3-3L6 12M9 15l-3-3c-3 0-4 2-4 5 0 2-1 4-1 4s3 0 5-1c3-1 4-3 3-5Z',
  },
  {
    href: '/assets',
    key: '素材库',
    icon: 'M3 7V5a2 2 0 0 1 2-2h4l3 3h7a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7ZM3 9h18',
  },
];
const tools = [
  { href: '/studio?kind=text_to_image', key: '文字生图', icon: '✧' },
  { href: '/studio?kind=image_to_image', key: '图片编辑', icon: '◩' },
  { href: '/studio?kind=image_to_video', key: '照片动画', icon: '▷' },
];

function active(href: string) {
  return href === '/'
    ? page.url === '/'
    : page.url.split('?')[0] === href.split('?')[0] &&
        (href.includes('?') ? page.url.includes(href.split('?')[1]) : true);
}
</script>
<template>
  <div class="weave-shell">
    <div v-if="menuOpen" class="sidebar-scrim" @click="menuOpen = false" />
    <aside
      class="weave-sidebar"
      :class="{ 'is-open': menuOpen }"
      :aria-label="t('Main navigation')"
    >
      <Link href="/" class="weave-logo" dir="ltr" @click="menuOpen = false"
        ><span class="logo-mark" aria-hidden="true"
          ><svg
            width="22"
            height="22"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="3"
            stroke-linecap="round"
            stroke-linejoin="round"
            focusable="false"
          >
            <path d="m3 5 4 14 5-10 5 10 4-14" />
          </svg> </span
        >Weave<span class="logo-ai">AI</span></Link
      >
      <Link href="/studio" class="sidebar-create" @click="menuOpen = false"
        ><span>＋</span>{{ t('开始创作')
        }}<span aria-hidden="true">↗</span></Link
      >
      <nav class="sidebar-links">
        <Link
          v-for="item in primary"
          :key="item.href"
          :href="item.href"
          :class="{ active: active(item.href) }"
          @click="menuOpen = false"
          ><svg
            class="nav-icon shrink-0"
            width="21"
            height="21"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.7"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
            focusable="false"
          >
            <path :d="item.icon" />
          </svg>
          {{ t(item.key) }}</Link
        >
      </nav>
      <p class="sidebar-caption">{{ t('创作工具') }}</p>
      <nav class="sidebar-links">
        <Link
          v-for="item in tools"
          :key="item.href"
          :href="item.href"
          :class="{ active: active(item.href) }"
          @click="menuOpen = false"
          ><span class="nav-icon" aria-hidden="true">{{ item.icon }}</span
          >{{ t(item.key) }}</Link
        >
      </nav>
      <div class="sidebar-bottom">
        <nav class="sidebar-links">
          <Link href="/wallet" @click="menuOpen = false"
            ><svg
              class="nav-icon shrink-0"
              width="21"
              height="21"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="1.7"
              stroke-linecap="round"
              stroke-linejoin="round"
              aria-hidden="true"
              focusable="false"
            >
              <path
                d="M20 8V5a2 2 0 0 0-2-2H5a3 3 0 0 0 0 6h15a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H5a3 3 0 0 1-3-3V6m19 7h-5a2 2 0 0 0 0 4h5m-4-2h.01"
              />
            </svg>
            {{ t('钱包') }}</Link
          ><Link href="/help" @click="menuOpen = false"
            ><span class="nav-icon" aria-hidden="true">ⓘ</span
            >{{ t('帮助') }}</Link
          ><Link
            v-if="page.props.auth.user"
            href="/settings"
            @click="menuOpen = false"
            ><span class="nav-icon" aria-hidden="true">⚙</span
            >{{ t('设置') }}</Link
          >
        </nav>
        <div class="sidebar-note">
          <span class="status-dot" />{{
            t('Recorded requests only. No generation or charges yet.')
          }}
        </div>
      </div>
    </aside>
    <div class="weave-workspace">
      <header class="weave-topbar">
        <div class="topbar-start">
          <button
            type="button"
            class="mobile-menu"
            :aria-label="t('Toggle navigation')"
            :aria-expanded="menuOpen"
            @click="menuOpen = !menuOpen"
          >
            ☰</button
          ><span class="topbar-wordmark">{{ t('Your creative space') }}</span>
        </div>
        <div class="topbar-actions">
          <InterfaceControls />
          <NConfigProvider
            v-if="page.props.auth.user"
            abstract
            :theme="theme === 'dark' ? darkTheme : null"
          >
            <NDropdown
              v-model:show="userMenuOpen"
              trigger="click"
              placement="bottom-end"
              :options="userMenuOptions"
              :node-props="() => ({ role: 'menuitem' })"
              :menu-props="
                () => ({ role: 'menu', 'aria-label': t('用户菜单') })
              "
              @select="selectUserAction"
            >
              <button
                class="user-avatar"
                type="button"
                :title="page.props.auth.user.name"
                :aria-label="t('用户菜单')"
                aria-haspopup="menu"
                :aria-expanded="userMenuOpen"
                :disabled="signingOut"
              >
                {{ page.props.auth.user.name.slice(0, 1).toUpperCase() }}
              </button>
            </NDropdown>
          </NConfigProvider>
          <Link v-else href="/login" class="topbar-login"
            >{{ t('登录') }}<span aria-hidden="true">↗</span></Link
          >
        </div>
      </header>
      <main class="weave-main"><slot /></main>
      <footer class="weave-footer">
        <span>© {{ new Date().getFullYear() }} WeaveAI</span
        ><Link href="/help">{{ t('帮助中心') }}</Link
        ><Link href="/support">{{ t('联系支持') }}</Link>
      </footer>
    </div>
  </div>
</template>
