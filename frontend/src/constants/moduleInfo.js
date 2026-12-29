export const MODULE_INFO = {
  dashboard: {
    title: 'Dashboard',
    purpose: 'View a live snapshot of daily hotel operations and activity.',
    capabilities: [
      'Check today’s occupancy and reservation totals.',
      'Compare booking trends by week, month, or year.',
      'Monitor room availability and recent activity.',
    ],
    steps: [
      'Review the top summary cards.',
      'Switch chart periods to compare trends.',
      'Click Refresh anytime for the latest numbers.',
    ],
  },

  checkIn: {
    title: 'Check In',
    purpose: 'Process arriving guests and assign them to their rooms.',
    capabilities: [
      'Filter arrivals by date, status, or guest.',
      'Assign available rooms to bookings.',
      'Confirm guest check-ins.',
    ],
    steps: [
      'Find the guest’s arrival for today.',
      'Assign an available physical room.',
      'Confirm check-in to start the stay.',
    ],
    note: 'Rooms must be clean and available before they can be assigned.',
  },

  checkOut: {
    title: 'Check Out',
    purpose: 'Complete guest departures and verify remaining balances.',
    capabilities: [
      'Switch between In-House stays and Departures.',
      'Review and settle remaining balances.',
      'Complete check-out and release rooms.',
    ],
    steps: [
      'Locate the guest’s active stay.',
      'Check if any balance needs payment.',
      'Confirm check-out to release the room.',
    ],
    note: 'Released rooms are queued for Housekeeping turnaround.',
  },

  reservations: {
    title: 'Reservations',
    purpose: 'Create, update, and track guest bookings.',
    capabilities: [
      'Create single or multi-room reservations.',
      'Filter by booking or payment status.',
      'Update dates, rooms, or cancel bookings.',
    ],
    steps: [
      'Click Add Reservation and select a guest.',
      'Pick stay dates and guest count.',
      'Choose available room types and save.',
    ],
    note: 'Room availability is based on active Physical Rooms and stay dates.',
  },

  rooms: {
    title: 'Rooms',
    purpose: 'Manage room types, pricing, and individual hotel rooms.',
    capabilities: [
      'Create Room Types with rates and capacity.',
      'Add numbered Physical Rooms by floor.',
      'Update room statuses as rooms turn over.',
    ],
    steps: [
      'Create a Room Type first (e.g., Deluxe Queen).',
      'Switch to Physical Rooms and add room numbers.',
      'Assign each room to a Room Type and save.',
    ],
    note: 'Always add Room Types before Physical Rooms—availability depends on active rooms.',
  },

  guests: {
    title: 'Guests',
    purpose: 'Manage guest profiles and contact information.',
    capabilities: [
      'Add and update guest profiles.',
      'Search and filter guests.',
      'View guest details and stay history.',
    ],
    steps: [
      'Search for an existing guest first.',
      'Click Add Guest if no profile exists.',
      'Enter guest details and save.',
    ],
    note: 'Guest profiles can be selected directly when creating reservations.',
  },

  payments: {
    title: 'Payments',
    purpose: 'Record reservation payments and track transactions.',
    capabilities: [
      'Record payments by cash, card, or transfer.',
      'Filter transactions by payment method.',
      'Issue refunds or void eligible entries.',
    ],
    steps: [
      'Click Record Payment or search a transaction.',
      'Select the reservation, amount, and method.',
      'Save to update the guest’s balance.',
    ],
    note: 'Payments and refunds automatically update reservation payment status.',
  },

  housekeeping: {
    title: 'Housekeeping',
    purpose: 'Track room cleaning tasks and confirm room readiness.',
    capabilities: [
      'Create and assign room cleaning tasks.',
      'Track tasks from Pending to Completed.',
      'Confirm room readiness for new guests.',
    ],
    steps: [
      'Create or open a cleaning task.',
      'Assign housekeeping staff and start work.',
      'Report completion and confirm room readiness.',
    ],
    note: 'Confirming readiness marks the room available again in Rooms.',
  },

  maintenance: {
    title: 'Maintenance',
    purpose: 'Log and track room and facility repair requests.',
    capabilities: [
      'Log repair issues with priority levels.',
      'Assign technicians and track repair progress.',
      'Verify and close completed repairs.',
    ],
    steps: [
      'Click Log Request and enter the issue.',
      'Assign a technician and start work.',
      'Report completion, then verify and close.',
    ],
    note: 'Maintenance technicians are managed in Staff Directory.',
  },

  inquiries: {
    title: 'Inquiries',
    purpose: 'Review reservation inquiries submitted from the website.',
    capabilities: [
      'Filter inquiries by follow-up status.',
      'View requested dates, room type, and notes.',
      'Update status and save staff follow-up notes.',
    ],
    steps: [
      'Filter by New to view recent inquiries.',
      'Open an inquiry to review guest details.',
      'Update status and add notes after replying.',
    ],
    note: 'Inquiries do not create bookings automatically—book confirmed stays in Reservations.',
  },

  reports: {
    title: 'Reports',
    purpose: 'Review hotel performance across bookings, revenue, occupancy, and guests.',
    capabilities: [
      'Switch between four report categories.',
      'Filter by preset or custom date ranges.',
      'Export reports as PDF or CSV.',
    ],
    steps: [
      'Choose a report category tab.',
      'Select a date range from the top right.',
      'Review charts and tables, or click Export.',
    ],
  },

  staffDirectory: {
    title: 'Staff Directory',
    purpose: 'Manage hotel employee profiles and portal access.',
    capabilities: [
      'Add and update employee records.',
      'Filter staff by department or status.',
      'Create login accounts for eligible staff.',
    ],
    steps: [
      'Click Add Staff Member to add a profile.',
      'Set department, position, and contact info.',
      'Create a login account if portal access is needed.',
    ],
    note: 'Active Housekeeping and Maintenance staff appear for task assignments.',
  },

  settings: {
    title: 'Settings',
    purpose: 'Configure hotel details, system preferences, and account options.',
    capabilities: [
      'Update Hotel Profile and general preferences.',
      'Configure reservation defaults and notifications.',
      'Switch theme appearance and manage your account.',
    ],
    steps: [
      'Select a category from the settings menu.',
      'Update the available preferences.',
      'Save your changes before switching sections.',
    ],
  },
}
