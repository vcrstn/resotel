import { computed, ref } from 'vue'
import { getPublicBranding } from '@/services/settingsService'

const DEFAULT_HOTEL_NAME = 'Resotel'

const hotelName = ref(DEFAULT_HOTEL_NAME)
const logoUrl = ref(null)
const hasCustomLogo = ref(false)
const updatedAt = ref(null)
const isLoaded = ref(false)
const isLoading = ref(false)

let inFlightPromise = null

function applyBranding(data) {
  if (!data || typeof data !== 'object') return

  const nextName = typeof data.hotel_name === 'string' && data.hotel_name.trim() !== ''
    ? data.hotel_name.trim()
    : DEFAULT_HOTEL_NAME
  const nextLogoUrl = typeof data.logo_url === 'string' && data.logo_url.trim() !== ''
    ? data.logo_url.trim()
    : null

  hotelName.value = nextName
  logoUrl.value = nextLogoUrl
  hasCustomLogo.value = Boolean(nextLogoUrl && data.has_custom_logo !== false)
  if (Object.prototype.hasOwnProperty.call(data, 'updated_at')) {
    updatedAt.value = data.updated_at || null
  }
  isLoaded.value = true
}

async function fetchBranding({ force = false } = {}) {
  if (isLoaded.value && !force) {
    return {
      hotel_name: hotelName.value,
      logo_url: logoUrl.value,
      has_custom_logo: hasCustomLogo.value,
    }
  }

  if (inFlightPromise && !force) {
    return inFlightPromise
  }

  isLoading.value = true
  inFlightPromise = (async () => {
    try {
      const response = await getPublicBranding()
      if (response?.data) {
        applyBranding(response.data)
      }
      return response?.data || null
    } catch {
      // Keep default Resotel branding gracefully if public branding cannot be loaded
      return null
    } finally {
      isLoading.value = false
      inFlightPromise = null
    }
  })()

  return inFlightPromise
}

export function useHotelBranding() {
  const displayBrandWordmark = computed(() =>
    (hotelName.value || DEFAULT_HOTEL_NAME).toUpperCase()
  )

  return {
    hotelName,
    displayBrandWordmark,
    logoUrl,
    hasCustomLogo,
    updatedAt,
    isLoaded,
    isLoading,
    fetchBranding,
    applyBranding,
  }
}
