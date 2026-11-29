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
    primary: '#142B49',
    'on-primary': '#FFFFFF',
    secondary: '#D5AD52',
    'on-secondary': '#142B49',
    accent: '#D5AD52',
    sidebar: '#142B49',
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
    background: '#111C2B',
    surface: '#17263B',
    'surface-variant': '#1E314A',
    'on-background': '#E2E8F0',
    'on-surface': '#E2E8F0',
    primary: '#D5AD52',
    'on-primary': '#111C2B',
    secondary: '#D5AD52',
    'on-secondary': '#111C2B',
    accent: '#D5AD52',
    sidebar: '#0D1623',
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
