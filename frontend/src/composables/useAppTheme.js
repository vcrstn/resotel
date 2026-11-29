import { computed } from 'vue'
import { useTheme } from 'vuetify'
import { THEME_STORAGE_KEY } from '@/plugins/vuetify'

export function useAppTheme() {
  const theme = useTheme()

  const isDark = computed(() => theme.global.current.value.dark)

  function toggleTheme() {
    const nextTheme = isDark.value ? 'resotelLight' : 'resotelDark'
    theme.global.name.value = nextTheme
    localStorage.setItem(THEME_STORAGE_KEY, nextTheme)
  }

  function setTheme(mode) {
    const nextTheme = mode === 'dark' ? 'resotelDark' : 'resotelLight'
    theme.global.name.value = nextTheme
    localStorage.setItem(THEME_STORAGE_KEY, nextTheme)
  }

  return {
    isDark,
    toggleTheme,
    setTheme,
  }
}
