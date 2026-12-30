export const CARD_NETWORK_OPTIONS = [
  { title: 'Visa', value: 'Visa' },
  { title: 'Mastercard', value: 'Mastercard' },
]

export const CARD_ISSUING_BANKS = [
  'BDO',
  'BPI',
  'Metrobank',
  'UnionBank',
  'Security Bank',
  'RCBC',
  'PNB',
  'Landbank',
  'Others',
]

export const ONLINE_CHANNEL_OPTIONS = [
  { title: 'GCash', value: 'gcash' },
  { title: 'Maya', value: 'maya' },
  { title: 'Bank Transfer', value: 'bank_transfer' },
  { title: 'Online Banking', value: 'online_banking' },
]

export const DEMO_OUTCOME_OPTIONS = [
  { title: 'Successful Payment', value: 'success' },
  { title: 'Declined Payment', value: 'declined' },
]

// Fictional, industry-standard test-only card numbers (never real accounts)
export const DEMO_TEST_CARD_PRESETS = {
  Visa: '4242424242424242',
  Mastercard: '5555555555554444',
}

export const DEMO_DECLINE_REASONS = {
  card: 'Simulated decline: Test card authorization was declined (insufficient demo funds).',
  online: 'Simulated decline: Demo online channel did not complete authorization.',
}

const ONLINE_CHANNEL_LABELS = {
  gcash: 'GCash',
  maya: 'Maya',
  bank_transfer: 'Bank Transfer',
  online_banking: 'Online Banking',
}

const ONLINE_CHANNEL_CODES = {
  gcash: 'GCASH',
  maya: 'MAYA',
  bank_transfer: 'BANK',
  online_banking: 'OBANK',
}

let referenceSequence = 0

export function isDemoSimulatedMethod(method) {
  const normalized = String(method ?? '').trim().toLowerCase()
  return normalized === 'card' || normalized === 'online'
}

export function sanitizeDigits(value, maxLength = 16) {
  return String(value ?? '')
    .replace(/\D/g, '')
    .slice(0, maxLength)
}

export function getCardLast4(rawCardNumber) {
  const digits = sanitizeDigits(rawCardNumber, 16)
  return digits.length >= 4 ? digits.slice(-4) : ''
}

/**
 * Mask a test card number so middle/leading digits are hidden and only the last 4 digits show.
 * Example: "4242424242424242" -> "•••• •••• •••• 4242"
 */
export function maskCardNumber(rawCardNumber) {
  const digits = sanitizeDigits(rawCardNumber, 16)
  if (!digits) return ''
  if (digits.length <= 4) return digits

  const maskedPrefix = '•'.repeat(digits.length - 4) + digits.slice(-4)
  return maskedPrefix.replace(/(.{4})/g, '$1 ').trim()
}

/**
 * Format MM/YY expiry input cleanly from raw digits.
 */
export function formatCardExpiry(rawValue) {
  const digits = sanitizeDigits(rawValue, 4)
  if (digits.length <= 2) return digits
  return `${digits.slice(0, 2)}/${digits.slice(2)}`
}

/**
 * Mask a demo online account/mobile number, leaving only the last 4 digits visible.
 * Example: "09171235678" -> "•••••••5678"
 */
export function maskAccountNumber(rawAccount) {
  const digits = sanitizeDigits(rawAccount, 20)
  if (!digits) return ''
  if (digits.length <= 4) return digits
  return `${'•'.repeat(digits.length - 4)}${digits.slice(-4)}`
}

export function getOnlineChannelLabel(channel) {
  return ONLINE_CHANNEL_LABELS[channel] || 'Online'
}

/**
 * Create clean channel-specific default fields for Online Demo Mode.
 * Switching channels calls this so obsolete values from the previous channel are cleared.
 */
export function createDefaultDemoOnlineDetails(channel = 'gcash') {
  const normalized = Object.prototype.hasOwnProperty.call(ONLINE_CHANNEL_LABELS, channel)
    ? channel
    : 'gcash'

  if (normalized === 'gcash' || normalized === 'maya') {
    return {
      channel: normalized,
      accountName: 'Demo Guest',
      mobileNumber: '09171235678',
      bankName: '',
      accountHolderName: '',
      senderAccountNumber: '',
      accountNumber: '',
      transactionReference: '',
    }
  }

  if (normalized === 'bank_transfer') {
    return {
      channel: 'bank_transfer',
      accountName: '',
      mobileNumber: '',
      bankName: 'BDO',
      accountHolderName: 'Demo Account Holder',
      senderAccountNumber: '001234561234',
      accountNumber: '',
      transactionReference: 'BT-DEMO-1001',
    }
  }

  return {
    channel: 'online_banking',
    accountName: '',
    mobileNumber: '',
    bankName: 'BPI',
    accountHolderName: 'Demo Account Holder',
    senderAccountNumber: '',
    accountNumber: '009876545678',
    transactionReference: 'OB-DEMO-1001',
  }
}

/**
 * Local client-side test validation for fictional Demo Card fields.
 * Card numbers and CVVs are NEVER sent to the backend.
 */
export function validateDemoCardDetails(details = {}, referenceDate = new Date()) {
  const errors = {}
  const network = String(details.network ?? '').trim()
  const issuingBank = String(details.issuingBank ?? '').trim()
  const cardholderName = String(details.cardholderName ?? '').trim()
  const cardDigits = sanitizeDigits(details.cardNumber, 16)
  const expiry = String(details.expiryDate ?? '').trim()
  const cvvDigits = sanitizeDigits(details.cvv, 4)

  if (!['Visa', 'Mastercard'].includes(network)) {
    errors.network = 'Select a card network.'
  }

  if (!CARD_ISSUING_BANKS.includes(issuingBank)) {
    errors.issuingBank = 'Select an issuing bank.'
  }

  if (cardholderName.length < 2) {
    errors.cardholderName = 'Enter a demo cardholder name.'
  }

  if (cardDigits.length !== 16) {
    errors.cardNumber = 'Enter a 16-digit fictional test card number.'
  }

  const expiryMatch = /^(\d{2})\/(\d{2})$/.exec(expiry)
  if (!expiryMatch) {
    errors.expiryDate = 'Use MM/YY format.'
  } else {
    const month = Number(expiryMatch[1])
    const year = 2000 + Number(expiryMatch[2])
    const currentYear = referenceDate.getFullYear()
    const currentMonth = referenceDate.getMonth() + 1
    if (month < 1 || month > 12) {
      errors.expiryDate = 'Enter a valid month (01–12).'
    } else if (year < currentYear || (year === currentYear && month < currentMonth)) {
      errors.expiryDate = 'Test expiry date is in the past.'
    }
  }

  if (cvvDigits.length < 3 || cvvDigits.length > 4) {
    errors.cvv = 'Enter 3–4 test digits.'
  }

  return {
    valid: Object.keys(errors).length === 0,
    errors,
  }
}

/**
 * Local client-side test validation for Demo Online channel fields.
 * Never requests real banking credentials, passwords, PINs, or OTPs.
 */
export function validateDemoOnlineDetails(details = {}) {
  const errors = {}
  const channel = String(details.channel ?? '').trim().toLowerCase()

  if (!Object.prototype.hasOwnProperty.call(ONLINE_CHANNEL_LABELS, channel)) {
    errors.channel = 'Select an online channel.'
    return { valid: false, errors }
  }

  if (channel === 'gcash' || channel === 'maya') {
    const accountName = String(details.accountName ?? '').trim()
    const mobileDigits = sanitizeDigits(details.mobileNumber, 16)

    if (accountName.length < 2) {
      errors.accountName = 'Enter a demo account name.'
    }
    if (mobileDigits.length < 4) {
      errors.mobileNumber = 'Enter a demo mobile number (min 4 digits).'
    }
  } else if (channel === 'bank_transfer') {
    const bankName = String(details.bankName ?? '').trim()
    const accountHolderName = String(details.accountHolderName ?? '').trim()
    const senderDigits = sanitizeDigits(details.senderAccountNumber, 20)
    const txRef = String(details.transactionReference ?? '').trim()

    if (!CARD_ISSUING_BANKS.includes(bankName)) {
      errors.bankName = 'Select a bank name.'
    }
    if (accountHolderName.length < 2) {
      errors.accountHolderName = 'Enter an account holder name.'
    }
    if (senderDigits.length < 4) {
      errors.senderAccountNumber = 'Enter a demo sender account number (min 4 digits).'
    }
    if (txRef.length < 3) {
      errors.transactionReference = 'Enter a transaction reference number.'
    }
  } else if (channel === 'online_banking') {
    const bankName = String(details.bankName ?? '').trim()
    const accountHolderName = String(details.accountHolderName ?? '').trim()
    const accountDigits = sanitizeDigits(details.accountNumber, 20)
    const txRef = String(details.transactionReference ?? '').trim()

    if (!CARD_ISSUING_BANKS.includes(bankName)) {
      errors.bankName = 'Select a bank name.'
    }
    if (accountHolderName.length < 2) {
      errors.accountHolderName = 'Enter an account holder name.'
    }
    if (accountDigits.length < 4) {
      errors.accountNumber = 'Enter a demo account number (min 4 digits).'
    }
    if (txRef.length < 3) {
      errors.transactionReference = 'Enter a transaction reference number.'
    }
  }

  return {
    valid: Object.keys(errors).length === 0,
    errors,
  }
}

/**
 * Generate a unique simulated transaction reference compatible with backend uniqueness rules.
 */
export function generateDemoTransactionReference({ method, network = 'Visa', channel = 'gcash' } = {}) {
  const normalizedMethod = String(method ?? '').trim().toLowerCase()
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')
  const timePart = `${String(now.getHours()).padStart(2, '0')}${String(now.getMinutes()).padStart(2, '0')}${String(now.getSeconds()).padStart(2, '0')}`

  referenceSequence = (referenceSequence + 1) % 10000
  const seqPart = String(referenceSequence).padStart(4, '0')
  const randPart = Math.random().toString(36).slice(2, 6).toUpperCase()

  if (normalizedMethod === 'card') {
    const netCode = network === 'Mastercard' ? 'MC' : 'VISA'
    return `DEMO-CARD-${netCode}-${y}${m}${d}-${timePart}${seqPart}${randPart}`
  }

  const chanCode = ONLINE_CHANNEL_CODES[channel] || 'ONLINE'
  return `DEMO-ONLINE-${chanCode}-${y}${m}${d}-${timePart}${seqPart}${randPart}`
}

/**
 * Execute a deterministic demo payment simulation for Card or Online payments.
 * Never persists data or contacts external gateways; never includes full card numbers or CVVs.
 */
export function simulateDemoTransaction({
  method,
  amount,
  outcome = 'success',
  cardDetails = {},
  onlineDetails = {},
} = {}) {
  const normalizedMethod = String(method ?? '').trim().toLowerCase()
  const numericAmount = Number(amount)

  if (!Number.isFinite(numericAmount) || numericAmount <= 0) {
    return {
      status: 'invalid',
      errors: { amount: 'Enter a valid payment amount greater than zero.' },
    }
  }

  if (normalizedMethod === 'card') {
    const validation = validateDemoCardDetails(cardDetails)
    if (!validation.valid) {
      return { status: 'invalid', errors: validation.errors }
    }

    const last4 = getCardLast4(cardDetails.cardNumber)
    const maskedSummary = `${cardDetails.network} • ${cardDetails.issuingBank} • •••• ${last4}`

    if (outcome === 'declined') {
      return {
        status: 'declined',
        method: 'card',
        amount: Math.round(numericAmount * 100) / 100,
        referenceNumber: null,
        channelLabel: cardDetails.network,
        maskedSummary,
        reason: DEMO_DECLINE_REASONS.card,
        demoNoteTag: null,
      }
    }

    const referenceNumber = generateDemoTransactionReference({
      method: 'card',
      network: cardDetails.network,
    })

    return {
      status: 'success',
      method: 'card',
      amount: Math.round(numericAmount * 100) / 100,
      referenceNumber,
      channelLabel: cardDetails.network,
      maskedSummary,
      reason: null,
      demoNoteTag: `[DEMO] Card (${maskedSummary})`,
    }
  }

  if (normalizedMethod === 'online') {
    const validation = validateDemoOnlineDetails(onlineDetails)
    if (!validation.valid) {
      return { status: 'invalid', errors: validation.errors }
    }

    const channel = String(onlineDetails.channel ?? '').trim().toLowerCase()
    const channelLabel = getOnlineChannelLabel(channel)
    let maskedSummary = channelLabel

    if (channel === 'gcash' || channel === 'maya') {
      const maskedMobile = maskAccountNumber(onlineDetails.mobileNumber)
      maskedSummary = `${channelLabel} • ${maskedMobile}`
    } else if (channel === 'bank_transfer') {
      const maskedSender = maskAccountNumber(onlineDetails.senderAccountNumber)
      maskedSummary = `${channelLabel} • ${onlineDetails.bankName} • ${maskedSender}`
    } else if (channel === 'online_banking') {
      const maskedAcct = maskAccountNumber(onlineDetails.accountNumber)
      maskedSummary = `${channelLabel} • ${onlineDetails.bankName} • ${maskedAcct}`
    }

    if (outcome === 'declined') {
      return {
        status: 'declined',
        method: 'online',
        amount: Math.round(numericAmount * 100) / 100,
        referenceNumber: null,
        channelLabel,
        maskedSummary,
        reason: DEMO_DECLINE_REASONS.online,
        demoNoteTag: null,
      }
    }

    const referenceNumber = generateDemoTransactionReference({
      method: 'online',
      channel,
    })

    return {
      status: 'success',
      method: 'online',
      amount: Math.round(numericAmount * 100) / 100,
      referenceNumber,
      channelLabel,
      maskedSummary,
      reason: null,
      demoNoteTag: `[DEMO] Online (${maskedSummary})`,
    }
  }

  return {
    status: 'invalid',
    errors: { method: 'Simulation is only used for Card and Online methods.' },
  }
}

/**
 * Build a backend-safe POST /api/reservations/{id}/payments payload.
 * - Cash: preserves existing Cash workflow untouched.
 * - Card / Online: requires a successful simulationResult; never sends card numbers, expiry, or CVV.
 */
export function buildRecordPaymentPayload({
  amount,
  method,
  paymentDate = '',
  defaultTodayDate = '',
  referenceNumber = '',
  notes = '',
  simulationResult = null,
} = {}) {
  const normalizedMethod = String(method ?? '').trim().toLowerCase()
  const trimmedNotes = String(notes ?? '').trim()

  if (isDemoSimulatedMethod(normalizedMethod)) {
    const numericAmount = Number(amount)
    if (
      !simulationResult ||
      simulationResult.status !== 'success' ||
      simulationResult.method !== normalizedMethod ||
      !simulationResult.referenceNumber ||
      !Number.isFinite(numericAmount) ||
      Math.abs(Number(simulationResult.amount) - numericAmount) >= 0.005
    ) {
      return null
    }

    const combinedNotes = [simulationResult.demoNoteTag, trimmedNotes]
      .filter(Boolean)
      .join(' — ')

    const payload = {
      amount,
      method: normalizedMethod,
      reference_number: simulationResult.referenceNumber,
      notes: combinedNotes,
    }

    if (paymentDate && paymentDate !== defaultTodayDate) {
      payload.paid_at = paymentDate
    }

    return payload
  }

  const payload = {
    amount,
    method: normalizedMethod,
    reference_number: referenceNumber,
    notes: trimmedNotes,
  }

  if (paymentDate && paymentDate !== defaultTodayDate) {
    payload.paid_at = paymentDate
  }

  return payload
}
