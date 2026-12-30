import { describe, it } from 'node:test'
import assert from 'node:assert/strict'
import {
  DEMO_TEST_CARD_PRESETS,
  createDefaultDemoOnlineDetails,
  maskCardNumber,
  maskAccountNumber,
  formatCardExpiry,
  validateDemoCardDetails,
  validateDemoOnlineDetails,
  generateDemoTransactionReference,
  simulateDemoTransaction,
  buildRecordPaymentPayload,
} from './demoPaymentSimulator.js'

describe('demoPaymentSimulator utility', () => {
  it('masks test card numbers and demo account numbers (up to 20 digits) to show only the last 4 digits', () => {
    assert.equal(maskCardNumber('4242424242424242'), '•••• •••• •••• 4242')
    assert.equal(maskCardNumber('5555 5555 5555 4444'), '•••• •••• •••• 4444')
    assert.equal(maskAccountNumber('09171235678'), '•••••••5678')
    assert.equal(maskAccountNumber('123456789012345678'), '••••••••••••••5678')
    assert.equal(formatCardExpiry('1228'), '12/28')
  })

  it('rejects payload creation when simulated amount does not match requested payment amount', () => {
    const sim = simulateDemoTransaction({
      method: 'card',
      amount: 3500,
      outcome: 'success',
      cardDetails: {
        network: 'Visa',
        issuingBank: 'BDO',
        cardholderName: 'Demo Cardholder',
        cardNumber: DEMO_TEST_CARD_PRESETS.Visa,
        expiryDate: '12/28',
        cvv: '123',
      },
    })

    assert.equal(
      buildRecordPaymentPayload({
        amount: 7000,
        method: 'card',
        simulationResult: sim,
      }),
      null
    )
  })

  it('preserves Cash payment payload unchanged without requiring simulation', () => {
    const payload = buildRecordPaymentPayload({
      amount: 3500,
      method: 'cash',
      paymentDate: '2026-12-30',
      defaultTodayDate: '2026-12-30',
      referenceNumber: 'OR-1001',
      notes: 'Cash at front desk',
      simulationResult: null,
    })

    assert.deepEqual(payload, {
      amount: 3500,
      method: 'cash',
      reference_number: 'OR-1001',
      notes: 'Cash at front desk',
    })
  })

  it('validates Demo Card fields locally and rejects invalid or expired test inputs', () => {
    const refDate = new Date(2026, 11, 30) // Dec 2026

    const valid = validateDemoCardDetails(
      {
        network: 'Visa',
        issuingBank: 'BDO',
        cardholderName: 'Demo Cardholder',
        cardNumber: DEMO_TEST_CARD_PRESETS.Visa,
        expiryDate: '12/28',
        cvv: '123',
      },
      refDate
    )
    assert.equal(valid.valid, true)

    const invalid = validateDemoCardDetails(
      {
        network: 'Visa',
        issuingBank: 'BDO',
        cardholderName: '',
        cardNumber: '4242',
        expiryDate: '01/20',
        cvv: '1',
      },
      refDate
    )
    assert.equal(invalid.valid, false)
    assert.ok(invalid.errors.cardholderName)
    assert.ok(invalid.errors.cardNumber)
    assert.ok(invalid.errors.expiryDate)
    assert.ok(invalid.errors.cvv)
  })

  it('simulates Card payment success and never includes card number, expiry, or CVV in backend payload', () => {
    const sim = simulateDemoTransaction({
      method: 'card',
      amount: 7000,
      outcome: 'success',
      cardDetails: {
        network: 'Visa',
        issuingBank: 'BDO',
        cardholderName: 'Demo Cardholder',
        cardNumber: DEMO_TEST_CARD_PRESETS.Visa,
        expiryDate: '12/28',
        cvv: '999',
      },
    })

    assert.equal(sim.status, 'success')
    assert.equal(sim.method, 'card')
    assert.equal(sim.amount, 7000)
    assert.match(sim.referenceNumber, /^DEMO-CARD-VISA-\d{8}-/)
    assert.equal(sim.maskedSummary, 'Visa • BDO • •••• 4242')

    const payload = buildRecordPaymentPayload({
      amount: 7000,
      method: 'card',
      paymentDate: '2026-12-30',
      defaultTodayDate: '2026-12-30',
      notes: 'UAT test',
      simulationResult: sim,
    })

    assert.ok(payload)
    assert.equal(payload.amount, 7000)
    assert.equal(payload.method, 'card')
    assert.equal(payload.reference_number, sim.referenceNumber)
    assert.equal(payload.notes, '[DEMO] Card (Visa • BDO • •••• 4242) — UAT test')

    // Ensure sensitive card credentials are never present in payload keys or serialized values
    const serialized = JSON.stringify(payload)
    assert.equal('card_number' in payload, false)
    assert.equal('cvv' in payload, false)
    assert.equal('expiry_date' in payload, false)
    assert.equal(serialized.includes(DEMO_TEST_CARD_PRESETS.Visa), false)
    assert.equal(serialized.includes('999'), false)
  })

  it('simulates Card payment decline and blocks backend payload creation', () => {
    const sim = simulateDemoTransaction({
      method: 'card',
      amount: 7000,
      outcome: 'declined',
      cardDetails: {
        network: 'Mastercard',
        issuingBank: 'BPI',
        cardholderName: 'Demo Cardholder',
        cardNumber: DEMO_TEST_CARD_PRESETS.Mastercard,
        expiryDate: '12/28',
        cvv: '456',
      },
    })

    assert.equal(sim.status, 'declined')
    assert.equal(sim.referenceNumber, null)
    assert.ok(sim.reason)

    const payload = buildRecordPaymentPayload({
      amount: 7000,
      method: 'card',
      simulationResult: sim,
    })
    assert.equal(payload, null)
  })

  it('clears obsolete channel-specific fields when switching online channels and validates each channel strictly', () => {
    const gcashDefaults = createDefaultDemoOnlineDetails('gcash')
    assert.equal(gcashDefaults.channel, 'gcash')
    assert.ok(gcashDefaults.mobileNumber)
    assert.equal(gcashDefaults.bankName, '')
    assert.equal(gcashDefaults.senderAccountNumber, '')
    assert.equal(gcashDefaults.transactionReference, '')

    const bankDefaults = createDefaultDemoOnlineDetails('bank_transfer')
    assert.equal(bankDefaults.channel, 'bank_transfer')
    assert.equal(bankDefaults.mobileNumber, '')
    assert.equal(bankDefaults.accountName, '')
    assert.ok(bankDefaults.bankName)
    assert.ok(bankDefaults.accountHolderName)
    assert.ok(bankDefaults.senderAccountNumber)
    assert.ok(bankDefaults.transactionReference)

    const obankDefaults = createDefaultDemoOnlineDetails('online_banking')
    assert.equal(obankDefaults.channel, 'online_banking')
    assert.equal(obankDefaults.mobileNumber, '')
    assert.equal(obankDefaults.senderAccountNumber, '')
    assert.ok(obankDefaults.bankName)
    assert.ok(obankDefaults.accountHolderName)
    assert.ok(obankDefaults.accountNumber)
    assert.ok(obankDefaults.transactionReference)

    // Missing required fields per channel are rejected
    const badWallet = validateDemoOnlineDetails({
      channel: 'maya',
      accountName: '',
      mobileNumber: '12',
    })
    assert.equal(badWallet.valid, false)
    assert.ok(badWallet.errors.accountName)
    assert.ok(badWallet.errors.mobileNumber)

    const badBank = validateDemoOnlineDetails({
      channel: 'bank_transfer',
      bankName: '',
      accountHolderName: '',
      senderAccountNumber: '12',
      transactionReference: '',
    })
    assert.equal(badBank.valid, false)
    assert.ok(badBank.errors.bankName)
    assert.ok(badBank.errors.accountHolderName)
    assert.ok(badBank.errors.senderAccountNumber)
    assert.ok(badBank.errors.transactionReference)

    const badOnlineBank = validateDemoOnlineDetails({
      channel: 'online_banking',
      bankName: 'BPI',
      accountHolderName: '',
      accountNumber: '',
      transactionReference: '1',
    })
    assert.equal(badOnlineBank.valid, false)
    assert.ok(badOnlineBank.errors.accountHolderName)
    assert.ok(badOnlineBank.errors.accountNumber)
    assert.ok(badOnlineBank.errors.transactionReference)
  })

  it('simulates Online payment success and decline across GCash, Maya, Bank Transfer, and Online Banking without persisting full account numbers', () => {
    const gcashSuccess = simulateDemoTransaction({
      method: 'online',
      amount: 3500,
      outcome: 'success',
      onlineDetails: {
        channel: 'gcash',
        accountName: 'Demo Guest',
        mobileNumber: '09171235678',
      },
    })
    assert.equal(gcashSuccess.status, 'success')
    assert.match(gcashSuccess.referenceNumber, /^DEMO-ONLINE-GCASH-\d{8}-/)
    assert.equal(gcashSuccess.maskedSummary, 'GCash • •••••••5678')

    const bankSuccess = simulateDemoTransaction({
      method: 'online',
      amount: 4500,
      outcome: 'success',
      onlineDetails: {
        channel: 'bank_transfer',
        bankName: 'BDO',
        accountHolderName: 'Demo Account Holder',
        senderAccountNumber: '001234561234',
        transactionReference: 'BT-DEMO-1001',
      },
    })
    assert.equal(bankSuccess.status, 'success')
    assert.match(bankSuccess.referenceNumber, /^DEMO-ONLINE-BANK-\d{8}-/)
    assert.equal(bankSuccess.maskedSummary, 'Bank Transfer • BDO • ••••••••1234')

    const bankPayload = buildRecordPaymentPayload({
      amount: 4500,
      method: 'online',
      simulationResult: bankSuccess,
    })
    assert.ok(bankPayload)
    assert.equal(JSON.stringify(bankPayload).includes('001234561234'), false)

    const obankDeclined = simulateDemoTransaction({
      method: 'online',
      amount: 3500,
      outcome: 'declined',
      onlineDetails: {
        channel: 'online_banking',
        bankName: 'UnionBank',
        accountHolderName: 'Demo Account Holder',
        accountNumber: '009876545678',
        transactionReference: 'OB-DEMO-2002',
      },
    })
    assert.equal(obankDeclined.status, 'declined')
    assert.equal(obankDeclined.referenceNumber, null)
    assert.equal(
      buildRecordPaymentPayload({
        amount: 3500,
        method: 'online',
        simulationResult: obankDeclined,
      }),
      null
    )
  })

  it('generates unique demo transaction references across rapid consecutive calls', () => {
    const refs = new Set()
    for (let i = 0; i < 100; i++) {
      refs.add(generateDemoTransactionReference({ method: 'card', network: 'Visa' }))
      refs.add(generateDemoTransactionReference({ method: 'online', channel: 'maya' }))
    }
    assert.equal(refs.size, 200)
  })
})
