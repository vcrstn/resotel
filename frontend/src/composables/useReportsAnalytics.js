import { computed } from 'vue'
import { useReservationsManagement, formatDisplayDate } from '@/composables/useReservationsManagement'
import { usePaymentsManagement, parsePesoAmount, formatPesoCompact, formatPesoExact, roundCurrency } from '@/composables/usePaymentsManagement'
import { useRoomsManagement } from '@/composables/useRoomsManagement'
import { useGuestsManagement } from '@/composables/useGuestsManagement'

export const REPORT_CATEGORIES = ['Reservations', 'Revenue', 'Occupancy', 'Guests']

export const DATE_RANGE_PRESETS = [
  { key: 'today', label: 'Today' },
  { key: 'last_7_days', label: 'Last 7 Days' },
  { key: 'last_30_days', label: 'Last 30 Days' },
  { key: 'this_month', label: 'This Month' },
  { key: 'last_month', label: 'Last Month' },
  { key: 'this_year', label: 'This Year' },
  { key: 'custom', label: 'Custom Date Range' },
]

export function toIsoDate(date) {
  const year = date.getFullYear()
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const day = String(date.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

export function parseIsoDate(isoStr) {
  if (!isoStr || typeof isoStr !== 'string') return null
  const parts = isoStr.trim().split('-')
  if (parts.length !== 3) return null
  const year = Number(parts[0])
  const month = Number(parts[1])
  const day = Number(parts[2])
  if (!year || !month || !day) return null
  const dt = new Date(year, month - 1, day)
  return Number.isNaN(dt.getTime()) ? null : dt
}

export function parseDisplayDateToIso(displayStr) {
  if (!displayStr) return ''
  if (/^\d{4}-\d{2}-\d{2}$/.test(String(displayStr).trim())) {
    return String(displayStr).trim()
  }
  const dt = new Date(displayStr)
  if (Number.isNaN(dt.getTime())) return ''
  return toIsoDate(dt)
}

export function resolveDateRangeBounds(presetKey, customStart = '', customEnd = '', referenceDate = new Date()) {
  const today = new Date(
    referenceDate.getFullYear(),
    referenceDate.getMonth(),
    referenceDate.getDate()
  )
  const todayIso = toIsoDate(today)

  switch (presetKey) {
    case 'today':
      return {
        key: 'today',
        label: 'Today',
        startDate: todayIso,
        endDate: todayIso,
      }

    case 'last_7_days': {
      const start = new Date(today)
      start.setDate(start.getDate() - 6)
      return {
        key: 'last_7_days',
        label: 'Last 7 Days',
        startDate: toIsoDate(start),
        endDate: todayIso,
      }
    }

    case 'this_month': {
      const start = new Date(today.getFullYear(), today.getMonth(), 1)
      return {
        key: 'this_month',
        label: 'This Month',
        startDate: toIsoDate(start),
        endDate: todayIso,
      }
    }

    case 'last_month': {
      const start = new Date(today.getFullYear(), today.getMonth() - 1, 1)
      const end = new Date(today.getFullYear(), today.getMonth(), 0)
      return {
        key: 'last_month',
        label: 'Last Month',
        startDate: toIsoDate(start),
        endDate: toIsoDate(end),
      }
    }

    case 'this_year': {
      const start = new Date(today.getFullYear(), 0, 1)
      const end = new Date(today.getFullYear(), 11, 31)
      return {
        key: 'this_year',
        label: 'This Year',
        startDate: toIsoDate(start),
        endDate: toIsoDate(end),
      }
    }

    case 'custom': {
      const validStart = parseIsoDate(customStart) ? customStart : todayIso
      const validEnd = parseIsoDate(customEnd) ? customEnd : validStart
      const [startDate, endDate] =
        validStart <= validEnd ? [validStart, validEnd] : [validEnd, validStart]
      return {
        key: 'custom',
        label: `${formatDisplayDate(startDate)} – ${formatDisplayDate(endDate)}`,
        startDate,
        endDate,
      }
    }

    case 'last_30_days':
    default: {
      const start = new Date(today)
      start.setDate(start.getDate() - 29)
      return {
        key: 'last_30_days',
        label: 'Last 30 Days',
        startDate: toIsoDate(start),
        endDate: todayIso,
      }
    }
  }
}

function isIsoWithinRange(isoStr, startDate, endDate) {
  if (!isoStr) return false
  return isoStr >= startDate && isoStr <= endDate
}

function doesStayOverlapRange(checkInIso, checkOutIso, startDate, endDate) {
  if (!checkInIso) return false
  const effectiveOut = checkOutIso && checkOutIso > checkInIso ? checkOutIso : checkInIso
  return checkInIso <= endDate && effectiveOut >= startDate
}

function buildTimeBuckets(startDate, endDate) {
  const start = parseIsoDate(startDate)
  const end = parseIsoDate(endDate)
  if (!start || !end || start > end) return []

  const totalDays = Math.round((end.getTime() - start.getTime()) / (1000 * 60 * 60 * 24)) + 1

  // Monthly buckets for ranges longer than 90 days (e.g. This Year)
  if (totalDays > 90) {
    const buckets = []
    const cursor = new Date(start.getFullYear(), start.getMonth(), 1)
    while (cursor <= end) {
      const mStart = new Date(cursor.getFullYear(), cursor.getMonth(), 1)
      const mEnd = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0)
      const bStart = mStart < start ? start : mStart
      const bEnd = mEnd > end ? end : mEnd
      buckets.push({
        label: cursor.toLocaleDateString('en-US', { month: 'short' }),
        startDate: toIsoDate(bStart),
        endDate: toIsoDate(bEnd),
      })
      cursor.setMonth(cursor.getMonth() + 1)
    }
    return buckets
  }

  // Daily buckets up to 8 days (Today, Last 7 Days)
  if (totalDays <= 8) {
    const buckets = []
    for (let i = 0; i < totalDays; i++) {
      const d = new Date(start)
      d.setDate(d.getDate() + i)
      const iso = toIsoDate(d)
      buckets.push({
        label: d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' }),
        startDate: iso,
        endDate: iso,
      })
    }
    return buckets
  }

  // Balanced multi-day buckets (5-6 periods) for 30 Days / This Month / Last Month / Custom
  const bucketCount = 6
  const chunkSize = Math.ceil(totalDays / bucketCount)
  const buckets = []
  let offset = 0
  while (offset < totalDays) {
    const bStart = new Date(start)
    bStart.setDate(bStart.getDate() + offset)
    const bEnd = new Date(start)
    bEnd.setDate(bEnd.getDate() + Math.min(totalDays - 1, offset + chunkSize - 1))
    buckets.push({
      label: `${bStart.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })}`,
      startDate: toIsoDate(bStart),
      endDate: toIsoDate(bEnd),
    })
    offset += chunkSize
  }
  return buckets
}

function escapeCsvCell(value) {
  const str = String(value ?? '')
  if (/[",\r\n]/.test(str)) {
    return `"${str.replace(/"/g, '""')}"`
  }
  return str
}

export function buildCsvContent({ title, periodLabel, summaryCards, columns, rows }) {
  const lines = []
  lines.push(escapeCsvCell(`Resotel — ${title}`))
  lines.push(`${escapeCsvCell('Date Range')},${escapeCsvCell(periodLabel)}`)
  lines.push(`${escapeCsvCell('Exported At')},${escapeCsvCell(new Date().toLocaleString('en-US'))}`)
  lines.push('')

  lines.push(`${escapeCsvCell('Metric')},${escapeCsvCell('Value')}`)
  for (const card of summaryCards) {
    lines.push(`${escapeCsvCell(card.title)},${escapeCsvCell(card.value)}`)
  }
  lines.push('')

  lines.push(columns.map((c) => escapeCsvCell(c.label)).join(','))
  for (const row of rows) {
    lines.push(columns.map((c) => escapeCsvCell(row[c.exportKey ?? c.key])).join(','))
  }

  return `\uFEFF${lines.join('\r\n')}`
}

export function buildPrintableReportHtml({ title, periodLabel, summaryCards, columns, rows }) {
  const escapeHtml = (val) =>
    String(val ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')

  const summaryHtml = summaryCards
    .map(
      (c) => `
      <div class="kpi">
        <div class="kpi-label">${escapeHtml(c.title)}</div>
        <div class="kpi-val">${escapeHtml(c.value)}</div>
      </div>`
    )
    .join('')

  const headersHtml = columns.map((c) => `<th>${escapeHtml(c.label)}</th>`).join('')
  const rowsHtml =
    rows.length > 0
      ? rows
          .map(
            (r) =>
              `<tr>${columns
                .map((c) => `<td>${escapeHtml(r[c.exportKey ?? c.key])}</td>`)
                .join('')}</tr>`
          )
          .join('')
      : `<tr><td colspan="${columns.length}" style="text-align:center;color:#64748b;padding:20px;">No records found for this period.</td></tr>`

  return `<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <title>Resotel — ${escapeHtml(title)}</title>
  <style>
    body { font-family: 'Plus Jakarta Sans', 'Segoe UI', Arial, sans-serif; color: #142247; margin: 28px; }
    .brand { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #EFBF04; padding-bottom: 12px; margin-bottom: 18px; }
    .brand h1 { font-size: 20px; margin: 0 0 4px 0; color: #142247; }
    .meta { font-size: 12px; color: #475569; }
    .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 10px; margin-bottom: 20px; }
    .kpi { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 12px; background: #f8fafc; }
    .kpi-label { font-size: 10px; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; margin-bottom: 4px; }
    .kpi-val { font-size: 18px; font-weight: 700; color: #142247; font-variant-numeric: tabular-nums; }
    table { width: 100%; border-collapse: collapse; font-size: 12px; }
    th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: 0.04em; background: #142247; color: #ffffff; padding: 8px 10px; }
    td { border-bottom: 1px solid #e2e8f0; padding: 8px 10px; font-variant-numeric: tabular-nums; }
    tr:nth-child(even) td { background: #f8fafc; }
  </style>
</head>
<body>
  <div class="brand">
    <div>
      <h1>Resotel — ${escapeHtml(title)}</h1>
      <div class="meta">Period: ${escapeHtml(periodLabel)}</div>
    </div>
    <div class="meta">Generated: ${escapeHtml(new Date().toLocaleString('en-US'))}</div>
  </div>
  <div class="kpis">${summaryHtml}</div>
  <table>
    <thead><tr>${headersHtml}</tr></thead>
    <tbody>${rowsHtml}</tbody>
  </table>
</body>
</html>`
}

export function useReportsAnalytics(rangePresetRef, customStartRef, customEndRef) {
  const { reservations } = useReservationsManagement()
  const { payments, getReservationPaymentSummary } = usePaymentsManagement()
  const { enrichedPhysicalRooms } = useRoomsManagement()
  const { enrichedGuests } = useGuestsManagement()

  const dateBounds = computed(() =>
    resolveDateRangeBounds(
      rangePresetRef.value,
      customStartRef?.value || '',
      customEndRef?.value || ''
    )
  )

  const timeBuckets = computed(() =>
    buildTimeBuckets(dateBounds.value.startDate, dateBounds.value.endDate)
  )

  // Normalized payment rows with ISO date derived consistently
  const normalizedPayments = computed(() =>
    payments.value.map((pay) => ({
      ...pay,
      isoDate: pay.paymentDate || parseDisplayDateToIso(pay.date),
      numericAmount: parsePesoAmount(pay.numericAmount ?? pay.amount),
    }))
  )

  // 1. RESERVATIONS REPORT
  const filteredReservations = computed(() => {
    const { startDate, endDate } = dateBounds.value
    return reservations.value.filter((r) =>
      isIsoWithinRange(r.checkInDate, startDate, endDate)
    )
  })

  const reservationsAnalytics = computed(() => {
    const list = filteredReservations.value
    const total = list.length
    const confirmed = list.filter((r) => r.status === 'Confirmed').length
    const checkedIn = list.filter((r) => r.status === 'Checked In').length
    const checkedOut = list.filter((r) => r.status === 'Checked Out').length
    const cancelled = list.filter((r) => r.status === 'Cancelled').length

    const series = timeBuckets.value.map((b) => ({
      label: b.label,
      value: list.filter((r) => isIsoWithinRange(r.checkInDate, b.startDate, b.endDate)).length,
    }))

    return {
      summaryCards: [
        { id: 'rep-rsv-total', title: 'Total Reservations', value: String(total), icon: 'mdi-calendar-multiple' },
        { id: 'rep-rsv-confirmed', title: 'Confirmed Reservations', value: String(confirmed), icon: 'mdi-calendar-check-outline' },
        { id: 'rep-rsv-checked-in', title: 'Checked-In Reservations', value: String(checkedIn), icon: 'mdi-door-open' },
        { id: 'rep-rsv-checked-out', title: 'Checked-Out Reservations', value: String(checkedOut), icon: 'mdi-exit-run' },
      ],
      chartTitle: 'Reservation Trends',
      chartUnit: 'reservations',
      chartType: 'bar',
      series,
      breakdownTitle: 'Status Distribution',
      breakdownItems: [
        { label: 'Confirmed', count: confirmed, color: '#142247', darkColor: '#63B3ED' },
        { label: 'Checked In', count: checkedIn, color: '#2B6CB0', darkColor: '#7FA9E0' },
        { label: 'Checked Out', count: checkedOut, color: '#EFBF04', darkColor: '#EFBF04' },
        { label: 'Cancelled', count: cancelled, color: '#C53030', darkColor: '#FC8181' },
      ],
      breakdownTotal: total,
      rows: list.map((r) => ({
        ...r,
        reservationRef: r,
      })),
    }
  })

  // 2. REVENUE REPORT (strictly distinguishes collected payments from unpaid reservations)
  const filteredPayments = computed(() => {
    const { startDate, endDate } = dateBounds.value
    return normalizedPayments.value.filter((p) =>
      isIsoWithinRange(p.isoDate, startDate, endDate)
    )
  })

  const revenueAnalytics = computed(() => {
    const payList = filteredPayments.value
    const paymentsCollected = roundCurrency(
      payList.reduce((sum, p) => sum + p.numericAmount, 0)
    )

    // Active non-cancelled reservations inside the selected date range
    const activeReservationsInRange = filteredReservations.value.filter(
      (r) => r.status !== 'Cancelled'
    )

    const outstandingBalance = roundCurrency(
      activeReservationsInRange.reduce(
        (sum, r) => sum + getReservationPaymentSummary(r).outstandingBalance,
        0
      )
    )

    // Total Revenue reflects billed revenue of active reservations vs collected ledger:
    // Use booked non-cancelled revenue in range (or collected if ledger includes older/standalone payments)
    const totalBilledInRange = roundCurrency(
      activeReservationsInRange.reduce(
        (sum, r) => sum + roundCurrency(r.totalAmount ?? parsePesoAmount(r.amount)),
        0
      )
    )
    const totalRevenue = totalBilledInRange > 0 ? totalBilledInRange : paymentsCollected

    const series = timeBuckets.value.map((b) => ({
      label: b.label,
      value: roundCurrency(
        payList
          .filter((p) => isIsoWithinRange(p.isoDate, b.startDate, b.endDate))
          .reduce((sum, p) => sum + p.numericAmount, 0)
      ),
    }))

    const byMethod = ['Card', 'Cash', 'Online'].map((method) => {
      const amount = roundCurrency(
        payList
          .filter((p) => p.method === method)
          .reduce((sum, p) => sum + p.numericAmount, 0)
      )
      return {
        label: method,
        count: amount,
        formatted: formatPesoCompact(amount),
        color: method === 'Card' ? '#142247' : method === 'Online' ? '#EFBF04' : '#2E7D32',
        darkColor: method === 'Card' ? '#63B3ED' : method === 'Online' ? '#EFBF04' : '#48BB78',
      }
    })

    const reservationMap = {}
    for (const r of reservations.value) {
      reservationMap[r.id] = r
    }

    return {
      summaryCards: [
        { id: 'rep-rev-total', title: 'Total Revenue', value: formatPesoCompact(totalRevenue), icon: 'mdi-cash-multiple' },
        { id: 'rep-rev-collected', title: 'Payments Collected', value: formatPesoCompact(paymentsCollected), icon: 'mdi-check-decagram-outline' },
        { id: 'rep-rev-outstanding', title: 'Outstanding Balance', value: formatPesoExact(outstandingBalance), icon: 'mdi-clock-alert-outline' },
      ],
      chartTitle: 'Revenue Trends (Collected)',
      chartUnit: 'PHP',
      chartIsCurrency: true,
      chartType: 'bar',
      series,
      breakdownTitle: 'Collected by Method',
      breakdownItems: byMethod,
      breakdownTotal: paymentsCollected,
      rows: payList.map((p) => ({
        ...p,
        linkedReservation: reservationMap[p.reservationId] || null,
      })),
    }
  })

  // 3. OCCUPANCY REPORT
  const occupancyAnalytics = computed(() => {
    const rooms = enrichedPhysicalRooms.value
    const operationalRooms = rooms.filter((r) => r.status !== 'Inactive')
    const occupiedCount = rooms.filter((r) => r.status === 'Occupied').length
    const availableCount = rooms.filter((r) => r.status === 'Available').length
    const maintenanceCount = rooms.filter((r) => r.status === 'Maintenance').length
    const cleaningCount = rooms.filter((r) => r.status === 'Cleaning').length

    const occupancyRate =
      operationalRooms.length > 0
        ? Math.round((occupiedCount / operationalRooms.length) * 100)
        : 0

    // Trends per bucket computed from active stays overlapping each bucket
    const activeReservations = reservations.value.filter(
      (r) => r.status !== 'Cancelled'
    )
    const series = timeBuckets.value.map((b) => {
      const overlappingRooms = activeReservations
        .filter((r) => doesStayOverlapRange(r.checkInDate, r.checkOutDate, b.startDate, b.endDate))
        .reduce((sum, r) => sum + (Number(r.roomsCount) || 1), 0)
      const pct =
        operationalRooms.length > 0
          ? Math.min(100, Math.round((overlappingRooms / operationalRooms.length) * 100))
          : 0
      return {
        label: b.label,
        value: pct,
      }
    })

    const activeStayByRoom = {}
    for (const r of reservations.value) {
      if (
        r.status === 'Checked In' &&
        r.roomNumber &&
        String(r.roomNumber).toLowerCase() !== 'unassigned'
      ) {
        activeStayByRoom[String(r.roomNumber).trim()] = r
      }
    }

    return {
      summaryCards: [
        { id: 'rep-occ-rate', title: 'Occupancy Rate', value: `${occupancyRate}%`, icon: 'mdi-chart-donut' },
        { id: 'rep-occ-occupied', title: 'Occupied Rooms', value: String(occupiedCount), icon: 'mdi-account-key-outline' },
        { id: 'rep-occ-available', title: 'Available Rooms', value: String(availableCount), icon: 'mdi-bed-outline' },
        { id: 'rep-occ-maint', title: 'Under Maintenance', value: String(maintenanceCount), icon: 'mdi-tools' },
      ],
      chartTitle: 'Occupancy Trends',
      chartUnit: '%',
      chartIsPercent: true,
      chartType: 'line',
      series,
      occupancyRate,
      operationalTotal: operationalRooms.length,
      breakdownTitle: 'Physical Room Status',
      breakdownItems: [
        { label: 'Occupied', count: occupiedCount, color: '#EFBF04', darkColor: '#EFBF04' },
        { label: 'Available', count: availableCount, color: '#142247', darkColor: '#63B3ED' },
        { label: 'Cleaning', count: cleaningCount, color: '#2B6CB0', darkColor: '#7FA9E0' },
        { label: 'Maintenance', count: maintenanceCount, color: '#D97706', darkColor: '#F6AD55' },
      ],
      breakdownTotal: operationalRooms.length,
      rows: rooms.map((rm) => {
        const currentStay = activeStayByRoom[String(rm.room_number).trim()] || null
        return {
          id: rm.id,
          roomNumber: rm.room_number,
          roomType: rm.roomTypeName,
          roomStatus: rm.status,
          currentReservationId: currentStay ? currentStay.id : '',
          currentReservationGuest: currentStay ? currentStay.guestName : '',
          currentReservationDisplay: currentStay
            ? `${currentStay.id} (${currentStay.guestName})`
            : '—',
          linkedReservation: currentStay,
        }
      }),
    }
  })

  // 4. GUESTS REPORT
  const guestsAnalytics = computed(() => {
    const { startDate, endDate } = dateBounds.value

    const guestsInPeriod = enrichedGuests.value.filter((g) => {
      const regInRange = isIsoWithinRange(g.registeredAt, startDate, endDate)
      const stayInRange = (g.reservations || []).some((r) =>
        doesStayOverlapRange(r.checkInDate, r.checkOutDate, startDate, endDate)
      )
      return regInRange || stayInRange
    })

    const newGuestsCount = guestsInPeriod.filter((g) =>
      isIsoWithinRange(g.registeredAt, startDate, endDate)
    ).length
    const returningGuestsCount = guestsInPeriod.filter((g) => g.isReturningGuest).length

    const series = timeBuckets.value.map((b) => ({
      label: b.label,
      value: enrichedGuests.value.filter((g) => {
        const regInBucket = isIsoWithinRange(g.registeredAt, b.startDate, b.endDate)
        const stayInBucket = (g.reservations || []).some((r) =>
          isIsoWithinRange(r.checkInDate, b.startDate, b.endDate)
        )
        return regInBucket || stayInBucket
      }).length,
    }))

    const mappedRows = guestsInPeriod.map((g) => {
      const classification = g.isReturningGuest
        ? 'Returning'
        : isIsoWithinRange(g.registeredAt, startDate, endDate)
        ? 'New'
        : 'Regular'
      return {
        ...g,
        displayName: g.fullDisplayName || g.name,
        contactSummary: `${g.email} • ${g.phone}`,
        classification,
      }
    })

    const returningCountExact = mappedRows.filter((r) => r.classification === 'Returning').length
    const newClassCountExact = mappedRows.filter((r) => r.classification === 'New').length
    const regularClassCountExact = mappedRows.filter((r) => r.classification === 'Regular').length

    return {
      summaryCards: [
        { id: 'rep-gst-total', title: 'Total Guests', value: String(guestsInPeriod.length), icon: 'mdi-account-group-outline' },
        { id: 'rep-gst-new', title: 'New Guests', value: String(newGuestsCount), icon: 'mdi-account-plus-outline' },
        { id: 'rep-gst-returning', title: 'Returning Guests', value: String(returningGuestsCount), icon: 'mdi-account-star-outline' },
      ],
      chartTitle: 'Guest Activity Trends',
      chartUnit: 'guests',
      chartType: 'bar',
      series,
      breakdownTitle: 'Guest Classification',
      breakdownItems: [
        { label: 'Returning', count: returningCountExact, color: '#EFBF04', darkColor: '#EFBF04' },
        { label: 'New', count: newClassCountExact, color: '#142247', darkColor: '#63B3ED' },
        { label: 'Regular', count: regularClassCountExact, color: '#2B6CB0', darkColor: '#7FA9E0' },
      ],
      breakdownTotal: mappedRows.length,
      rows: mappedRows,
    }
  })

  function getCategoryReport(category) {
    switch (category) {
      case 'Revenue':
        return revenueAnalytics.value
      case 'Occupancy':
        return occupancyAnalytics.value
      case 'Guests':
        return guestsAnalytics.value
      case 'Reservations':
      default:
        return reservationsAnalytics.value
    }
  }

  return {
    dateBounds,
    reservationsAnalytics,
    revenueAnalytics,
    occupancyAnalytics,
    guestsAnalytics,
    getCategoryReport,
  }
}
