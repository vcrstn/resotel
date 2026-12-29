import '@mdi/font/css/materialdesignicons.css'
import 'vuetify/styles'
import { createVuetify } from 'vuetify'

const resotelLightTheme = {
  dark: false,
  colors: {
    background: '#F1F5F9',
    surface: '#FFFFFF',
    'surface-bright': '#FFFFFF',
    'surface-light': '#F8FAFC',
    'surface-variant': '#F8FAFC',
    'on-background': '#142247',
    'on-surface': '#142247',
    'on-surface-variant': '#64748B',
    primary: '#142247',
    'on-primary': '#FFFFFF',
    secondary: '#C89340',
    'on-secondary': '#FFFFFF',
    accent: '#C89340',
    sidebar: '#142247',
    'on-sidebar': '#F8FAFC',
    info: '#2563EB',
    success: '#15803D',
    warning: '#B45309',
    error: '#B91C1C',
  },
  variables: {
    'border-color': '#CBD5E1',
    'border-opacity': 0.9,
    'high-emphasis-opacity': 0.95,
    'medium-emphasis-opacity': 0.68,
    'disabled-opacity': 0.42,
    'hover-opacity': 0.05,
    'focus-opacity': 0.1,
    'activated-opacity': 0.1,
  },
}

const resotelDarkTheme = {
  dark: true,
  colors: {
    background: '#111C35',
    surface: '#192640',
    'surface-bright': '#202E49',
    'surface-light': '#202E49',
    'surface-variant': '#202E49',
    'on-background': '#F4F5F8',
    'on-surface': '#F4F5F8',
    'on-surface-variant': '#AAB5CC',
    primary: '#E5B45C',
    'on-primary': '#0B132B',
    secondary: '#E5B45C',
    'on-secondary': '#0B132B',
    accent: '#E5B45C',
    sidebar: '#0B132B',
    'on-sidebar': '#F4F5F8',
    info: '#6CA6DF',
    success: '#5CC18A',
    warning: '#E5A854',
    error: '#E57373',
  },
  variables: {
    'border-color': '#2C3B56',
    'border-opacity': 0.85,
    'high-emphasis-opacity': 0.96,
    'medium-emphasis-opacity': 0.72,
    'disabled-opacity': 0.42,
    'hover-opacity': 0.06,
    'focus-opacity': 0.12,
    'activated-opacity': 0.12,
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
