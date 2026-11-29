/**
 * Dummy / Sample Data for Resotel Frontend Initialization.
 * Clearly separated from live API logic.
 */

export const dashboardKpis = [
  {
    id: 'total-rooms',
    title: 'Total Rooms',
    value: '120',
    trend: '+2%',
    trendUp: true,
    icon: 'mdi-bed-outline',
    iconBg: 'rgba(20, 43, 73, 0.1)',
    iconColor: '#142B49',
  },
  {
    id: 'total-reservations',
    title: 'Total Reservations',
    value: '48',
    trend: '+12%',
    trendUp: true,
    icon: 'mdi-calendar-check-outline',
    iconBg: 'rgba(213, 173, 82, 0.16)',
    iconColor: '#D5AD52',
  },
  {
    id: 'total-guests',
    title: 'Total Guests',
    value: '142',
    trend: '+8%',
    trendUp: true,
    icon: 'mdi-account-group-outline',
    iconBg: 'rgba(43, 108, 176, 0.14)',
    iconColor: '#2B6CB0',
  },
  {
    id: 'total-revenue',
    title: 'Total Revenue',
    value: '₱245,800',
    trend: '+15%',
    trendUp: true,
    icon: 'mdi-cash-multiple',
    iconBg: 'rgba(213, 173, 82, 0.16)',
    iconColor: '#D5AD52',
  },
]

export const reservationOverviewSeries = {
  days: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'],
  thisMonth: [39, 46, 48, 56, 65, 63, 66],
  lastMonth: [25, 31, 37, 36, 42, 47, 51],
}

export const roomAvailabilityStats = {
  occupancyPercentage: 78,
  total: 120,
  breakdown: [
    { label: 'Available', count: 94, color: '#142B49' },
    { label: 'Occupied', count: 24, color: '#D5AD52' },
    { label: 'Maintenance', count: 2, color: '#94A3B8' },
  ],
}

export const recentReservations = [
  {
    id: 'RSV-2026-1124',
    guestName: 'Maria Santos',
    guestEmail: 'maria@email.com',
    roomType: 'Deluxe Room',
    roomNumber: '304',
    checkIn: 'Nov 24, 2026',
    checkOut: 'Nov 27, 2026',
    amount: '₱10,500',
    status: 'Confirmed',
  },
  {
    id: 'RSV-2026-1123',
    guestName: 'Juan Dela Cruz',
    guestEmail: 'juan@email.com',
    roomType: 'Superior Room',
    roomNumber: '210',
    checkIn: 'Nov 23, 2026',
    checkOut: 'Nov 26, 2026',
    amount: '₱12,000',
    status: 'Checked In',
  },
  {
    id: 'RSV-2026-1122',
    guestName: 'Ana Reyes',
    guestEmail: 'ana@email.com',
    roomType: 'Executive Suite',
    roomNumber: '501',
    checkIn: 'Nov 22, 2026',
    checkOut: 'Nov 25, 2026',
    amount: '₱18,000',
    status: 'Checked Out',
  },
  {
    id: 'RSV-2026-1121',
    guestName: 'Carlo Mendoza',
    guestEmail: 'carlo@email.com',
    roomType: 'Family Room',
    roomNumber: '402',
    checkIn: 'Nov 21, 2026',
    checkOut: 'Nov 23, 2026',
    amount: '₱14,000',
    status: 'Cancelled',
  },
  {
    id: 'RSV-2026-1120',
    guestName: 'Elena Villanueva',
    guestEmail: 'elena.v@email.com',
    roomType: 'Deluxe Room',
    roomNumber: '308',
    checkIn: 'Nov 25, 2026',
    checkOut: 'Nov 28, 2026',
    amount: '₱10,500',
    status: 'Confirmed',
  },
]

export const sampleRooms = [
  {
    id: 'RM-101',
    name: 'Deluxe Room',
    number: '304',
    capacity: '2 Guests • 1 King Bed',
    pricePerNight: '₱3,500',
    status: 'Available',
    floor: '3rd Floor',
  },
  {
    id: 'RM-102',
    name: 'Superior Room',
    number: '210',
    capacity: '2 Guests • 1 Queen Bed',
    pricePerNight: '₱4,000',
    status: 'Occupied',
    floor: '2nd Floor',
  },
  {
    id: 'RM-103',
    name: 'Executive Suite',
    number: '501',
    capacity: '3 Guests • 1 King Bed + Lounge',
    pricePerNight: '₱6,000',
    status: 'Available',
    floor: '5th Floor',
  },
  {
    id: 'RM-104',
    name: 'Family Room',
    number: '402',
    capacity: '4 Guests • 2 Queen Beds',
    pricePerNight: '₱7,000',
    status: 'Maintenance',
    floor: '4th Floor',
  },
]

export const sampleGuests = [
  {
    id: 'G-001',
    name: 'Maria Santos',
    email: 'maria@email.com',
    phone: '+63 912 345 6789',
    totalStays: 5,
    vipStatus: 'Gold Member',
  },
  {
    id: 'G-002',
    name: 'Juan Dela Cruz',
    email: 'juan@email.com',
    phone: '+63 912 987 6543',
    totalStays: 3,
    vipStatus: 'Regular',
  },
  {
    id: 'G-003',
    name: 'Ana Reyes',
    email: 'ana@email.com',
    phone: '+63 917 111 2222',
    totalStays: 2,
    vipStatus: 'Regular',
  },
  {
    id: 'G-004',
    name: 'Carlo Mendoza',
    email: 'carlo@email.com',
    phone: '+63 919 333 4444',
    totalStays: 4,
    vipStatus: 'Gold Member',
  },
]

export const samplePayments = [
  {
    id: 'PAY-001',
    reservationId: 'RSV-1124',
    guestName: 'Maria Santos',
    amount: '₱7,000',
    method: 'Card',
    status: 'Paid',
    date: 'Nov 24, 2026',
  },
  {
    id: 'PAY-002',
    reservationId: 'RSV-1123',
    guestName: 'Juan Dela Cruz',
    amount: '₱4,000',
    method: 'Cash',
    status: 'Paid',
    date: 'Nov 23, 2026',
  },
  {
    id: 'PAY-003',
    reservationId: 'RSV-1122',
    guestName: 'Ana Reyes',
    amount: '₱6,000',
    method: 'Online',
    status: 'Paid',
    date: 'Nov 22, 2026',
  },
]
