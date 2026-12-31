import api from '@/services/api'

/**
 * Fetch the authenticated user's own account profile.
 */
export async function getAccountProfile(config = {}) {
  const response = await api.get('/account/profile', config)
  return response.data
}

/**
 * Update the authenticated user's own profile fields (name, email, contact_number).
 */
export async function updateAccountProfile({ name, email, contact_number } = {}, config = {}) {
  const payload = {
    name: String(name ?? '').trim(),
    email: String(email ?? '').trim(),
    contact_number:
      contact_number === null || contact_number === undefined || String(contact_number).trim() === ''
        ? null
        : String(contact_number).trim(),
  }

  const response = await api.patch('/account/profile', payload, config)
  return response.data
}

/**
 * Upload or replace the authenticated user's own profile photo.
 */
export async function uploadAccountAvatar(file, config = {}) {
  const formData = new FormData()
  formData.append('avatar', file)

  const response = await api.post('/account/avatar', formData, {
    timeout: 30000,
    ...config,
  })
  return response.data
}

/**
 * Remove the authenticated user's profile photo and restore default initials avatar.
 */
export async function removeAccountAvatar(config = {}) {
  const response = await api.delete('/account/avatar', config)
  return response.data
}

/**
 * Change the authenticated user's password using the existing Laravel password endpoint.
 */
export async function changeAccountPassword(
  { currentPassword, password, passwordConfirmation },
  config = {}
) {
  const response = await api.post(
    '/auth/password',
    {
      current_password: String(currentPassword ?? ''),
      password: String(password ?? ''),
      password_confirmation: String(passwordConfirmation ?? ''),
    },
    config
  )
  return response.data
}
