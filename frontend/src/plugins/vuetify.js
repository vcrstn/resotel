import '@mdi/font/css/materialdesignicons.css'
import 'vuetify/styles'
import { createVuetify } from 'vuetify'

const resotelLightTheme = {
  dark: false,
  colors: {
    background: '#F5F6F8',
    surface: '#FFFFFF',
    'surface-variant': '#EEF1F5',
    'on-background': '#263445',
    'on-surface': '#263445',
    primary: '#142247',
    'on-primary': '#FFFFFF',
    secondary: '#EFBF04',
    'on-secondary': '#142247',
    accent: '#EFBF04',
    sidebar: '#142247',
    'on-sidebar': '#FFFFFF',
    info: '#2B6CB0',
    success: '#2E7D32',
    warning: '#D97706',
    error: '#C53030',
  },
}

const resotelDarkTheme = {
  dark: true,
  colors: {
    background: '#0D162E',
    surface: '#142247',
    'surface-variant': '#1B2D59',
    'on-background': '#E2E8F0',
    'on-surface': '#E2E8F0',
    primary: '#EFBF04',
    'on-primary': '#142247',
    secondary: '#EFBF04',
    'on-secondary': '#142247',
    accent: '#EFBF04',
    sidebar: '#142247',
    'on-sidebar': '#E2E8F0',
    info: '#63B3ED',
    success: '#48BB78',
    warning: '#F6AD55',
    error: '#FC8181',
  },
}

export const THEME_STORAGE_KEY = 'resotel_theme_mode'

const savedTheme =
  typeof window !== 'undefined'
    ? localStorage.getItem(THEME_STORAGE_KEY) || 'resotelLight'
    : 'resotelLight'

export default createVuetify({
  theme: {
    defaultTheme: savedTheme === 'resotelDark' ? 'resotelDark' : 'resotelLight',
    themes: {
      resotelLight: resotelLightTheme,
      resotelDark: resotelDarkTheme,
    },
  },
  defaults: {
    VCard: {
      elevation: 0,
      rounded: 'lg',
    },
    VBtn: {
      rounded: 'md',
      elevation: 0,
    },
    VTextField: {
      variant: 'outlined',
      density: 'comfortable',
      hideDetails: 'auto',
    },
    VSelect: {
      variant: 'outlined',
      density: 'comfortable',
      hideDetails: 'auto',
    },
  },
})
