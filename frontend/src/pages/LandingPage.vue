<template>
  <div class="landing-page">
    <!-- 1. Sticky Navbar -->
    <header class="landing-navbar" :class="{ 'is-scrolled': isScrolled }">
      <div class="landing-container landing-navbar__inner">
        <a
          href="#top"
          class="landing-brand"
          aria-label="Resotel Home"
          @click.prevent="scrollToSection('top')"
        >
          <ResotelLogo
            :compact="true"
            :stacked="false"
            :show-tagline="false"
            icon-color="#E5B45C"
            :icon-size="38"
          />
          <span class="landing-brand__wordmark">RESOTEL</span>
        </a>

        <nav class="landing-nav-links" aria-label="Primary navigation">
          <a
            v-for="link in navLinks"
            :key="link.target"
            :href="`#${link.target}`"
            class="landing-nav-link"
            @click.prevent="scrollToSection(link.target)"
          >
            {{ link.label }}
          </a>
        </nav>

        <div class="landing-nav-actions">
          <router-link to="/login" class="landing-btn landing-btn--outline landing-btn--nav">
            Staff Login
          </router-link>
          <button
            type="button"
            class="landing-btn landing-btn--gold landing-btn--nav"
            @click="scrollToSection('inquiry')"
          >
            Reserve Now
          </button>
        </div>

        <button
          type="button"
          class="landing-mobile-toggle"
          :aria-expanded="mobileMenuOpen"
          aria-label="Toggle navigation menu"
          @click="mobileMenuOpen = !mobileMenuOpen"
        >
          <v-icon :icon="mobileMenuOpen ? 'mdi-close' : 'mdi-menu'" size="24" />
        </button>
      </div>

      <!-- Mobile Dropdown Menu -->
      <div v-if="mobileMenuOpen" class="landing-mobile-menu">
        <div class="landing-container landing-mobile-menu__inner">
          <a
            v-for="link in navLinks"
            :key="link.target"
            :href="`#${link.target}`"
            class="landing-mobile-menu__link"
            @click.prevent="handleMobileNav(link.target)"
          >
            {{ link.label }}
          </a>
          <div class="landing-mobile-menu__actions">
            <router-link
              to="/login"
              class="landing-btn landing-btn--outline"
              @click="mobileMenuOpen = false"
            >
              Staff Login
            </router-link>
            <button
              type="button"
              class="landing-btn landing-btn--gold"
              @click="handleMobileNav('inquiry')"
            >
              Reserve Now
            </button>
          </div>
        </div>
      </div>
    </header>

    <main id="top">
      <!-- 2. Hero Section + Floating Availability Bar -->
      <section class="landing-hero">
        <img
          :src="heroBg"
          alt="Resotel luxury lobby illuminated at night"
          class="landing-hero__bg"
        />
        <div class="landing-hero__scrim" aria-hidden="true" />

        <div class="landing-container landing-hero__inner">
          <div class="landing-hero__copy">
            <h1 class="landing-hero__headline">
              Stay. Relax. <em class="landing-hero__accent">Reconnect.</em>
            </h1>
            <p class="landing-hero__subtext">
              Experience refined comfort and timeless elegance at Resotel.
            </p>
            <div class="landing-hero__actions">
              <button
                type="button"
                class="landing-btn landing-btn--gold"
                @click="scrollToSection('inquiry')"
              >
                <span>Reserve Now</span>
                <v-icon icon="mdi-arrow-right" size="17" />
              </button>
              <button
                type="button"
                class="landing-btn landing-btn--outline"
                @click="scrollToSection('rooms')"
              >
                <span>Explore Rooms</span>
                <v-icon icon="mdi-arrow-right" size="17" />
              </button>
            </div>
          </div>

          <!-- Floating Availability Bar -->
          <form
            class="availability-bar"
            aria-label="Quick room availability search"
            @submit.prevent="handleCheckAvailability"
          >
            <label class="availability-field">
              <v-icon icon="mdi-calendar-outline" size="19" class="availability-field__icon" />
              <span class="availability-field__meta">
                <span class="availability-field__label">Check-in</span>
                <input
                  v-model="availability.checkIn"
                  type="date"
                  class="availability-field__control"
                  :min="todayIso"
                  aria-label="Check-in date"
                />
              </span>
            </label>

            <label class="availability-field">
              <v-icon icon="mdi-calendar-check-outline" size="19" class="availability-field__icon" />
              <span class="availability-field__meta">
                <span class="availability-field__label">Check-out</span>
                <input
                  v-model="availability.checkOut"
                  type="date"
                  class="availability-field__control"
                  :min="availability.checkIn || todayIso"
                  aria-label="Check-out date"
                />
              </span>
            </label>

            <label class="availability-field">
              <v-icon icon="mdi-account-group-outline" size="19" class="availability-field__icon" />
              <span class="availability-field__meta">
                <span class="availability-field__label">Guests</span>
                <select
                  v-model="availability.guests"
                  class="availability-field__control availability-field__select"
                  aria-label="Number of guests"
                >
                  <option v-for="option in guestOptions" :key="option" :value="option">
                    {{ option }}
                  </option>
                </select>
              </span>
            </label>

            <label class="availability-field availability-field--last">
              <v-icon icon="mdi-bed-outline" size="19" class="availability-field__icon" />
              <span class="availability-field__meta">
                <span class="availability-field__label">Room Type</span>
                <select
                  v-model="availability.roomType"
                  class="availability-field__control availability-field__select"
                  aria-label="Preferred room type"
                >
                  <option value="">Any Room</option>
                  <option v-for="room in rooms" :key="room.name" :value="room.name">
                    {{ room.name }}
                  </option>
                </select>
              </span>
            </label>

            <button type="submit" class="landing-btn landing-btn--gold availability-bar__submit">
              Check Availability
            </button>
          </form>
        </div>
      </section>

      <!-- 3. Our Rooms & Suites (#rooms) -->
      <section id="rooms" class="landing-section landing-section--navy">
        <div class="landing-container">
          <div class="section-header section-header--centered">
            <div class="section-eyebrow-row">
              <span class="section-eyebrow-line" aria-hidden="true" />
              <span class="section-eyebrow">ACCOMMODATIONS</span>
              <span class="section-eyebrow-line" aria-hidden="true" />
            </div>
            <h2 class="section-heading">Our Rooms &amp; Suites</h2>
          </div>

          <div class="rooms-grid">
            <article v-for="room in rooms" :key="room.name" class="room-card">
              <div class="room-card__media">
                <img :src="room.image" :alt="room.name" class="room-card__img" loading="lazy" />
              </div>
              <div class="room-card__body">
                <h3 class="room-card__title">{{ room.name }}</h3>
                <p class="room-card__desc">{{ room.description }}</p>

                <div class="room-card__meta">
                  <span class="room-card__meta-item">
                    <v-icon icon="mdi-account-outline" size="15" />
                    {{ room.guests }}
                  </span>
                  <span class="room-card__meta-item">
                    <v-icon icon="mdi-bed-king-outline" size="15" />
                    {{ room.bed }}
                  </span>
                </div>

                <div class="room-card__footer">
                  <div class="room-card__price">
                    <span class="room-card__amount">{{ room.price }}</span>
                    <span class="room-card__unit">/ night</span>
                  </div>
                  <button
                    type="button"
                    class="room-card__cta"
                    @click="inquireForRoom(room.name)"
                  >
                    <span>Inquire</span>
                    <v-icon icon="mdi-arrow-right" size="15" />
                  </button>
                </div>
              </div>
            </article>
          </div>
        </div>
      </section>

      <!-- 4. Hotel Amenities & About (#amenities & #about) -->
      <section class="landing-section landing-section--deep">
        <div class="landing-container experience-grid">
          <!-- Left Column: Hotel Amenities -->
          <div id="amenities" class="amenities-col">
            <div class="section-header">
              <span class="section-eyebrow">EXPERIENCE</span>
              <h2 class="section-heading">Hotel Amenities</h2>
            </div>

            <div class="amenities-grid">
              <article v-for="amenity in amenities" :key="amenity.label" class="amenity-card">
                <span class="amenity-card__icon" aria-hidden="true" v-html="amenity.svg" />
                <h3 class="amenity-card__label">{{ amenity.label }}</h3>
              </article>
            </div>
          </div>

          <!-- Right Column: More Than Just a Stay -->
          <div id="about" class="about-col">
            <div class="about-media">
              <img
                :src="aboutLobbyImg"
                alt="Grand Resotel lobby lounge with chandelier and floral centerpiece"
                class="about-media__img"
                loading="lazy"
              />
            </div>

            <h2 class="section-heading about-col__heading">More Than Just a Stay.</h2>
            <p class="about-col__text">
              At Resotel, we believe in creating memorable experiences. From luxurious
              accommodations to world-class service, every moment here is designed for your
              comfort.
            </p>
            <button
              type="button"
              class="text-gold-link"
              @click="scrollToSection('contact')"
            >
              <span>Discover Our Story</span>
              <v-icon icon="mdi-arrow-right" size="16" />
            </button>
          </div>
        </div>
      </section>

      <!-- 5. Contact & Reservation Inquiry (#contact / #inquiry) -->
      <section id="contact" class="landing-section landing-section--navy landing-section--contact">
        <div class="landing-container contact-grid">
          <!-- Left Column: Get in Touch -->
          <div class="contact-info-col">
            <div class="section-header">
              <span class="section-eyebrow">CONTACT US</span>
              <h2 class="section-heading">Get in Touch</h2>
            </div>

            <ul class="contact-list">
              <li v-for="item in contactItems" :key="item.label" class="contact-list__item">
                <span class="contact-list__badge" aria-hidden="true">
                  <v-icon :icon="item.icon" size="18" />
                </span>
                <div>
                  <span class="contact-list__text">{{ item.value }}</span>
                  <span v-if="item.sub" class="contact-list__text contact-list__text--sub">
                    {{ item.sub }}
                  </span>
                </div>
              </li>
            </ul>
          </div>

          <!-- Right Column: Reservation Inquiry Form -->
          <div id="inquiry" class="inquiry-col">
            <div class="inquiry-card">
              <h3 class="inquiry-card__title">Reservation Inquiry</h3>

              <div v-if="inquirySubmitted" class="inquiry-success" role="status">
                <div class="inquiry-success__header">
                  <v-icon icon="mdi-check-circle-outline" size="22" class="inquiry-success__icon" />
                  <h4 class="inquiry-success__title">Inquiry Received</h4>
                </div>
                <p class="inquiry-success__text">
                  Thank you, <strong>{{ inquirySubmittedSummary.fullName }}</strong>. Our reservations
                  team has received your request for
                  <strong>{{ inquirySubmittedSummary.roomType }}</strong>
                  ({{ inquirySubmittedSummary.checkIn }} to {{ inquirySubmittedSummary.checkOut }})
                  and will reach out to <strong>{{ inquirySubmittedSummary.email }}</strong> shortly.
                </p>
                <button
                  type="button"
                  class="text-gold-link"
                  @click="resetInquiryForm"
                >
                  <span>Send another inquiry</span>
                  <v-icon icon="mdi-arrow-right" size="15" />
                </button>
              </div>

              <form v-else class="inquiry-form" novalidate @submit.prevent="handleSubmitInquiry">
                <div class="inquiry-form__grid">
                  <div class="inquiry-field">
                    <label for="inq-name" class="inquiry-label">
                      Full Name <span class="inquiry-req">*</span>
                    </label>
                    <input
                      id="inq-name"
                      v-model="inquiry.fullName"
                      type="text"
                      placeholder="Enter your full name"
                      class="inquiry-input"
                      :class="{ 'is-invalid': errors.fullName }"
                    />
                    <span v-if="errors.fullName" class="inquiry-error">{{ errors.fullName }}</span>
                  </div>

                  <div class="inquiry-field">
                    <label for="inq-email" class="inquiry-label">
                      Email <span class="inquiry-req">*</span>
                    </label>
                    <input
                      id="inq-email"
                      v-model="inquiry.email"
                      type="email"
                      placeholder="Enter your email address"
                      class="inquiry-input"
                      :class="{ 'is-invalid': errors.email }"
                    />
                    <span v-if="errors.email" class="inquiry-error">{{ errors.email }}</span>
                  </div>

                  <div class="inquiry-field">
                    <label for="inq-room" class="inquiry-label">
                      Preferred Room Type <span class="inquiry-req">*</span>
                    </label>
                    <select
                      id="inq-room"
                      v-model="inquiry.roomType"
                      class="inquiry-input inquiry-select"
                      :class="{ 'is-invalid': errors.roomType }"
                    >
                      <option value="">Select a room type</option>
                      <option v-for="room in rooms" :key="room.name" :value="room.name">
                        {{ room.name }} — {{ room.price }} / night
                      </option>
                    </select>
                    <span v-if="errors.roomType" class="inquiry-error">{{ errors.roomType }}</span>
                  </div>

                  <div class="inquiry-field">
                    <span class="inquiry-label">
                      Preferred Check-in / Check-out <span class="inquiry-req">*</span>
                    </span>
                    <div class="inquiry-dates-row">
                      <input
                        id="inq-checkin"
                        v-model="inquiry.checkIn"
                        type="date"
                        :min="todayIso"
                        aria-label="Preferred check-in date"
                        class="inquiry-input inquiry-input--date"
                        :class="{ 'is-invalid': errors.dates }"
                      />
                      <input
                        id="inq-checkout"
                        v-model="inquiry.checkOut"
                        type="date"
                        :min="inquiry.checkIn || todayIso"
                        aria-label="Preferred check-out date"
                        class="inquiry-input inquiry-input--date"
                        :class="{ 'is-invalid': errors.dates }"
                      />
                    </div>
                    <span v-if="errors.dates" class="inquiry-error">{{ errors.dates }}</span>
                  </div>

                  <div class="inquiry-field">
                    <label for="inq-guests" class="inquiry-label">
                      Guests <span class="inquiry-req">*</span>
                    </label>
                    <select
                      id="inq-guests"
                      v-model="inquiry.guests"
                      class="inquiry-input inquiry-select"
                      :class="{ 'is-invalid': errors.guests }"
                    >
                      <option value="">Select number of guests</option>
                      <option v-for="option in guestOptions" :key="option" :value="option">
                        {{ option }}
                      </option>
                    </select>
                    <span v-if="errors.guests" class="inquiry-error">{{ errors.guests }}</span>
                  </div>

                  <div class="inquiry-field">
                    <label for="inq-message" class="inquiry-label">Message (Optional)</label>
                    <textarea
                      id="inq-message"
                      v-model="inquiry.message"
                      rows="3"
                      placeholder="Any special requests?"
                      class="inquiry-input inquiry-textarea"
                    />
                  </div>
                </div>

                <button type="submit" class="landing-btn landing-btn--gold inquiry-submit">
                  <span>Send Inquiry</span>
                  <v-icon icon="mdi-arrow-right" size="16" />
                </button>
              </form>
            </div>
          </div>
        </div>
      </section>
    </main>

    <!-- 6. Footer -->
    <footer class="landing-footer">
      <div class="landing-container landing-footer__grid">
        <div class="landing-footer__brand">
          <div class="landing-brand">
            <ResotelLogo
              :compact="true"
              :stacked="false"
              :show-tagline="false"
              icon-color="#E5B45C"
              :icon-size="38"
            />
            <span class="landing-brand__wordmark">RESOTEL</span>
          </div>
          <p class="landing-footer__tagline">Stay. Relax. Reconnect.</p>
        </div>

        <div class="landing-footer__col">
          <h4 class="landing-footer__heading">Quick Links</h4>
          <ul class="landing-footer__list">
            <li v-for="link in navLinks" :key="link.target">
              <a
                :href="`#${link.target}`"
                class="landing-footer__link"
                @click.prevent="scrollToSection(link.target)"
              >
                {{ link.label }}
              </a>
            </li>
          </ul>
        </div>

        <div class="landing-footer__col">
          <h4 class="landing-footer__heading">Guest Services</h4>
          <ul class="landing-footer__list">
            <li><a href="#contact" class="landing-footer__link" @click.prevent="scrollToSection('contact')">FAQs</a></li>
            <li><a href="#contact" class="landing-footer__link" @click.prevent="scrollToSection('contact')">Policies</a></li>
            <li><a href="#contact" class="landing-footer__link" @click.prevent="scrollToSection('contact')">Terms &amp; Conditions</a></li>
          </ul>
        </div>

        <div class="landing-footer__col">
          <h4 class="landing-footer__heading">Staff Portal</h4>
          <ul class="landing-footer__list">
            <li>
              <router-link to="/login" class="landing-footer__link">Staff Login</router-link>
            </li>
          </ul>
        </div>

        <div class="landing-footer__social-col">
          <div class="landing-footer__socials" aria-label="Resotel social channels">
            <a href="#contact" class="landing-social-link" aria-label="Facebook" @click.prevent="scrollToSection('contact')">
              <v-icon icon="mdi-facebook" size="18" />
            </a>
            <a href="#contact" class="landing-social-link" aria-label="Instagram" @click.prevent="scrollToSection('contact')">
              <v-icon icon="mdi-instagram" size="18" />
            </a>
            <a href="#contact" class="landing-social-link" aria-label="X" @click.prevent="scrollToSection('contact')">
              <v-icon icon="mdi-twitter" size="18" />
            </a>
            <a href="#contact" class="landing-social-link" aria-label="YouTube" @click.prevent="scrollToSection('contact')">
              <v-icon icon="mdi-youtube" size="18" />
            </a>
          </div>
          <p class="landing-footer__copy">© 2026 RESOTEL. All rights reserved.</p>
        </div>
      </div>
    </footer>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, onBeforeUnmount } from 'vue'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import heroBg from '@/assets/login-bg.jpg'
import deluxeRoomImg from '@/assets/deluxe-room.jpg'
import executiveSuiteImg from '@/assets/executive-suite.jpg'
import presidentialSuiteImg from '@/assets/presidential-suite.jpg'
import aboutLobbyImg from '@/assets/about-lobby.jpg'

const navLinks = [
  { label: 'Rooms', target: 'rooms' },
  { label: 'Amenities', target: 'amenities' },
  { label: 'About', target: 'about' },
  { label: 'Contact', target: 'contact' },
]

const guestOptions = ['1 Guest', '2 Guests', '3 Guests', '4 Guests', '5+ Guests']

const rooms = [
  {
    name: 'Deluxe Room',
    description: 'A cozy and elegant space for your perfect getaway.',
    guests: '2 Guests',
    bed: '1 King Bed',
    price: '₱5,500',
    image: deluxeRoomImg,
  },
  {
    name: 'Executive Suite',
    description: 'More space. More comfort. More luxury.',
    guests: '4 Guests',
    bed: '1 King Bed',
    price: '₱8,500',
    image: executiveSuiteImg,
  },
  {
    name: 'Presidential Suite',
    description: 'An unparalleled stay in our most luxurious suite.',
    guests: '2 Guests',
    bed: '1 King Bed',
    price: '₱15,000',
    image: presidentialSuiteImg,
  },
]

const amenities = [
  {
    label: 'Swimming Pool',
    svg: '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12c2-2 4-2 6 0s4 2 6 0 4-2 6 0 2 1 2 1"/><path d="M2 17c2-2 4-2 6 0s4 2 6 0 4-2 6 0 2 1 2 1"/><path d="M9 8V5a2 2 0 1 1 4 0"/><path d="M15 8V5a2 2 0 1 1 4 0"/></svg>',
  },
  {
    label: 'Fine Dining',
    svg: '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 17h16"/><path d="M12 7v-2"/><path d="M5 17a7 7 0 0 1 14 0"/><path d="M2 20h20"/></svg>',
  },
  {
    label: 'Spa & Wellness',
    svg: '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20c4-2 7-5 7-9-3 0-5 1.5-7 4-2-2.5-4-4-7-4 0 4 3 7 7 9Z"/><path d="M12 15c1.5-2.5 2-5.5 0-9-2 3.5-1.5 6.5 0 9Z"/><path d="M5 13c-1.5-1-2.5-2.5-2.5-4.5 2 0 3.5.5 4.8 1.6"/><path d="M19 13c1.5-1 2.5-2.5 2.5-4.5-2 0-3.5.5-4.8 1.6"/></svg>',
  },
  {
    label: 'Fitness Center',
    svg: '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="m6.5 6.5 11 11"/><path d="m21 21-1-1"/><path d="m3 3 1 1"/><path d="m18 22 4-4"/><path d="m2 6 4-4"/><path d="m3 10 7-7"/><path d="m14 21 7-7"/></svg>',
  },
  {
    label: 'Complimentary Wi-Fi',
    svg: '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>',
  },
  {
    label: '24/7 Guest Services',
    svg: '<svg viewBox="0 0 24 24" width="28" height="28" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M18 17a6 6 0 0 0-12 0"/><path d="M12 7v4"/><path d="M10 7h4"/><path d="M3 17h18"/><path d="M5 20h14"/></svg>',
  },
]

const contactItems = [
  {
    label: 'Address',
    icon: 'mdi-map-marker-outline',
    value: '123 Elegance Avenue,',
    sub: 'Davao City, Philippines',
  },
  {
    label: 'Phone',
    icon: 'mdi-phone-outline',
    value: '+63 912 345 6789',
  },
  {
    label: 'Email',
    icon: 'mdi-email-outline',
    value: 'hello@resotel.com',
  },
  {
    label: 'Front Desk',
    icon: 'mdi-clock-outline',
    value: 'Front Desk: 24/7',
  },
]

const todayIso = new Date().toISOString().split('T')[0]

const isScrolled = ref(false)
const mobileMenuOpen = ref(false)

const availability = reactive({
  checkIn: '',
  checkOut: '',
  guests: '1 Guest',
  roomType: '',
})

const inquiry = reactive({
  fullName: '',
  email: '',
  roomType: '',
  checkIn: '',
  checkOut: '',
  guests: '',
  message: '',
})

const errors = reactive({
  fullName: '',
  email: '',
  roomType: '',
  dates: '',
  guests: '',
})

const inquirySubmitted = ref(false)
const inquirySubmittedSummary = reactive({
  fullName: '',
  email: '',
  roomType: '',
  checkIn: '',
  checkOut: '',
})

function handleScroll() {
  isScrolled.value = window.scrollY > 24
}

onMounted(() => {
  handleScroll()
  window.addEventListener('scroll', handleScroll, { passive: true })
})

onBeforeUnmount(() => {
  window.removeEventListener('scroll', handleScroll)
})

function scrollToSection(id) {
  if (id === 'top') {
    window.scrollTo({ top: 0, behavior: 'smooth' })
    return
  }
  const el = document.getElementById(id)
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
}

function handleMobileNav(target) {
  mobileMenuOpen.value = false
  scrollToSection(target)
}

function handleCheckAvailability() {
  inquirySubmitted.value = false
  if (availability.checkIn) inquiry.checkIn = availability.checkIn
  if (availability.checkOut) inquiry.checkOut = availability.checkOut
  if (availability.guests) inquiry.guests = availability.guests
  if (availability.roomType) inquiry.roomType = availability.roomType
  scrollToSection('inquiry')
}

function inquireForRoom(roomName) {
  inquirySubmitted.value = false
  inquiry.roomType = roomName
  errors.roomType = ''
  scrollToSection('inquiry')
}

function clearErrors() {
  errors.fullName = ''
  errors.email = ''
  errors.roomType = ''
  errors.dates = ''
  errors.guests = ''
}

function handleSubmitInquiry() {
  clearErrors()
  let valid = true

  if (!inquiry.fullName.trim()) {
    errors.fullName = 'Please enter your full name.'
    valid = false
  }

  const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
  if (!inquiry.email.trim()) {
    errors.email = 'Please enter your email address.'
    valid = false
  } else if (!emailPattern.test(inquiry.email.trim())) {
    errors.email = 'Please enter a valid email address.'
    valid = false
  }

  if (!inquiry.roomType) {
    errors.roomType = 'Please select a preferred room type.'
    valid = false
  }

  if (!inquiry.checkIn || !inquiry.checkOut) {
    errors.dates = 'Please select both check-in and check-out dates.'
    valid = false
  } else if (inquiry.checkOut <= inquiry.checkIn) {
    errors.dates = 'Check-out date must be after check-in date.'
    valid = false
  }

  if (!inquiry.guests) {
    errors.guests = 'Please select the number of guests.'
    valid = false
  }

  if (!valid) return

  inquirySubmittedSummary.fullName = inquiry.fullName.trim()
  inquirySubmittedSummary.email = inquiry.email.trim()
  inquirySubmittedSummary.roomType = inquiry.roomType
  inquirySubmittedSummary.checkIn = inquiry.checkIn
  inquirySubmittedSummary.checkOut = inquiry.checkOut
  inquirySubmitted.value = true
}

function resetInquiryForm() {
  inquiry.fullName = ''
  inquiry.email = ''
  inquiry.roomType = ''
  inquiry.checkIn = ''
  inquiry.checkOut = ''
  inquiry.guests = ''
  inquiry.message = ''
  clearErrors()
  inquirySubmitted.value = false
}
</script>

<style scoped>
.landing-page {
  min-height: 100vh;
  background-color: #080d1a;
  color: #f8fafc;
  font-family: var(--font-sans);
  overflow-x: hidden;
}

.landing-container {
  width: 100%;
  max-width: 1220px;
  margin: 0 auto;
  padding: 0 24px;
  box-sizing: border-box;
}

/* Shared Buttons */
.landing-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 12px 24px;
  border-radius: 8px;
  font-family: var(--font-sans);
  font-size: 0.875rem;
  font-weight: 600;
  line-height: 1.2;
  text-decoration: none;
  cursor: pointer;
  transition: background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease, transform 0.18s ease;
}

.landing-btn:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
}

.landing-btn--nav {
  padding: 9px 18px;
  font-size: 0.8125rem;
}

.landing-btn--gold {
  background-color: #e5b45c;
  color: #080d1a;
  border: 1px solid #e5b45c;
}

.landing-btn--gold:hover {
  background-color: #d9ad03;
  border-color: #d9ad03;
}

.landing-btn--outline {
  background-color: rgba(8, 13, 26, 0.35);
  color: #f8fafc;
  border: 1px solid rgba(226, 232, 240, 0.35);
}

.landing-btn--outline:hover {
  border-color: #e5b45c;
  color: #e5b45c;
  background-color: rgba(229, 180, 92, 0.08);
}

.text-gold-link {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: transparent;
  border: none;
  padding: 0;
  color: #e5b45c;
  font-family: var(--font-sans);
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: color 0.16s ease, gap 0.16s ease;
}

.text-gold-link:hover {
  color: #efbf04;
  gap: 10px;
}

/* 1. Sticky Navbar */
.landing-navbar {
  position: fixed;
  top: 0;
  left: 0;
  right: 0;
  z-index: 40;
  background-color: rgba(8, 13, 26, 0.72);
  backdrop-filter: blur(12px);
  border-bottom: 1px solid rgba(30, 46, 82, 0.7);
  transition: background-color 0.2s ease, border-color 0.2s ease;
}

.landing-navbar.is-scrolled {
  background-color: rgba(8, 13, 26, 0.92);
  border-bottom-color: #1e2e52;
}

.landing-navbar__inner {
  height: 76px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
}

.landing-brand {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  text-decoration: none;
  flex-shrink: 0;
}

.landing-brand__wordmark {
  font-family: var(--font-display);
  font-size: 1.55rem;
  font-weight: 500;
  letter-spacing: 0.22em;
  line-height: 1;
  color: #f8fafc;
}

.landing-nav-links {
  display: none;
  align-items: center;
  gap: 32px;
}

.landing-nav-link {
  color: #cbd5e1;
  text-decoration: none;
  font-size: 0.875rem;
  font-weight: 500;
  transition: color 0.16s ease;
}

.landing-nav-link:hover {
  color: #e5b45c;
}

.landing-nav-actions {
  display: none;
  align-items: center;
  gap: 12px;
}

.landing-mobile-toggle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  border: 1px solid #1e2e52;
  border-radius: 8px;
  background: rgba(13, 22, 48, 0.65);
  color: #f8fafc;
  cursor: pointer;
}

.landing-mobile-menu {
  background-color: rgba(8, 13, 26, 0.97);
  border-top: 1px solid #1e2e52;
  border-bottom: 1px solid #1e2e52;
}

.landing-mobile-menu__inner {
  padding-top: 16px;
  padding-bottom: 20px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.landing-mobile-menu__link {
  color: #e2e8f0;
  text-decoration: none;
  font-size: 0.95rem;
  font-weight: 500;
  padding: 6px 0;
}

.landing-mobile-menu__actions {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 8px;
}

/* 2. Hero Section + Floating Availability Bar */
.landing-hero {
  position: relative;
  min-height: 680px;
  padding-top: 76px;
  display: flex;
  align-items: flex-end;
  overflow: hidden;
  background-color: #080d1a;
}

.landing-hero__bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  display: block;
}

.landing-hero__scrim {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(
      to top,
      rgba(8, 13, 26, 0.92) 0%,
      rgba(8, 13, 26, 0.28) 38%,
      rgba(8, 13, 26, 0.35) 100%
    ),
    linear-gradient(
      to right,
      rgba(8, 13, 26, 0.86) 0%,
      rgba(8, 13, 26, 0.6) 46%,
      rgba(8, 13, 26, 0.22) 100%
    );
}

.landing-hero__inner {
  position: relative;
  z-index: 2;
  padding-top: 88px;
  padding-bottom: 44px;
  display: flex;
  flex-direction: column;
  gap: 56px;
}

.landing-hero__copy {
  max-width: 680px;
}

.landing-hero__headline {
  font-family: var(--font-display);
  font-size: clamp(2.6rem, 5.4vw, 4.4rem);
  font-weight: 500;
  line-height: 1.06;
  color: #f8fafc;
  text-shadow: 0 2px 18px rgba(0, 0, 0, 0.72);
  margin: 0;
}

.landing-hero__accent {
  font-style: italic;
  font-weight: 500;
  color: #e5b45c;
}

.landing-hero__subtext {
  font-size: 1.05rem;
  font-weight: 400;
  line-height: 1.65;
  color: #e2e8f0;
  text-shadow: 0 2px 14px rgba(0, 0, 0, 0.8);
  max-width: 480px;
  margin: 18px 0 0;
}

.landing-hero__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 14px;
  margin-top: 30px;
}

/* Floating Availability Bar */
.availability-bar {
  display: grid;
  grid-template-columns: 1fr;
  gap: 12px;
  background-color: rgba(11, 18, 34, 0.9);
  backdrop-filter: blur(12px);
  border: 1px solid #1e2e52;
  border-radius: 12px;
  padding: 14px;
  box-shadow: 0 20px 44px rgba(0, 0, 0, 0.42);
}

.availability-field {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 8px 14px;
  border-radius: 8px;
  border: 1px solid rgba(30, 46, 82, 0.7);
  background-color: rgba(8, 13, 26, 0.45);
  cursor: pointer;
}

.availability-field__icon {
  color: #e5b45c;
  flex-shrink: 0;
}

.availability-field__meta {
  display: flex;
  flex-direction: column;
  width: 100%;
  min-width: 0;
}

.availability-field__label {
  font-size: 0.72rem;
  font-weight: 600;
  color: #f8fafc;
  letter-spacing: 0.03em;
}

.availability-field__control {
  background: transparent;
  border: none;
  color: #cbd5e1;
  font-family: var(--font-sans);
  font-size: 0.82rem;
  padding: 2px 0 0;
  width: 100%;
  outline: none;
  color-scheme: dark;
}

.availability-field__select {
  cursor: pointer;
}

.availability-field__select option {
  background-color: #0d1630;
  color: #f8fafc;
}

.availability-bar__submit {
  width: 100%;
  padding: 14px 24px;
  white-space: nowrap;
}

/* Section Helpers */
.landing-section {
  padding: 76px 0;
}

.landing-section--navy {
  background-color: #0b1224;
  border-top: 1px solid rgba(30, 46, 82, 0.55);
}

.landing-section--deep {
  background-color: #080d1a;
  border-top: 1px solid rgba(30, 46, 82, 0.55);
}

.landing-section--contact {
  scroll-margin-top: 76px;
}

#rooms,
#amenities,
#about,
#inquiry {
  scroll-margin-top: 90px;
}

.section-header {
  margin-bottom: 32px;
}

.section-header--centered {
  text-align: center;
  margin-bottom: 42px;
}

.section-eyebrow-row {
  display: inline-flex;
  align-items: center;
  gap: 16px;
  margin-bottom: 10px;
}

.section-eyebrow-line {
  width: 56px;
  height: 1px;
  background-color: rgba(229, 180, 92, 0.38);
}

.section-eyebrow {
  display: inline-block;
  font-family: var(--font-sans);
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.22em;
  text-transform: uppercase;
  color: #e5b45c;
  margin-bottom: 6px;
}

.section-eyebrow-row .section-eyebrow {
  margin-bottom: 0;
}

.section-heading {
  font-family: var(--font-display);
  font-size: clamp(2rem, 3.2vw, 2.75rem);
  font-weight: 500;
  line-height: 1.15;
  color: #f8fafc;
  margin: 0;
}

/* 3. Rooms Grid */
.rooms-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 24px;
}

.room-card {
  background-color: #0d1630;
  border: 1px solid #1e2e52;
  border-radius: 12px;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  transition: transform 0.2s ease, border-color 0.2s ease;
}

.room-card:hover {
  transform: translateY(-3px);
  border-color: rgba(229, 180, 92, 0.55);
}

.room-card__media {
  position: relative;
  aspect-ratio: 16 / 10;
  overflow: hidden;
  background-color: #080d1a;
}

.room-card__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  transition: transform 0.35s ease;
}

.room-card:hover .room-card__img {
  transform: scale(1.04);
}

.room-card__body {
  padding: 22px;
  display: flex;
  flex-direction: column;
  flex: 1 1 auto;
}

.room-card__title {
  font-family: var(--font-display);
  font-size: 1.65rem;
  font-weight: 500;
  color: #f8fafc;
  line-height: 1.2;
  margin: 0 0 8px;
}

.room-card__desc {
  font-size: 0.875rem;
  line-height: 1.55;
  color: #a0aec0;
  margin: 0 0 16px;
}

.room-card__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  font-size: 0.8rem;
  color: #cbd5e1;
  padding-bottom: 18px;
  margin-bottom: auto;
  border-bottom: 1px solid rgba(30, 46, 82, 0.7);
}

.room-card__meta-item {
  display: inline-flex;
  align-items: center;
  gap: 6px;
}

.room-card__footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-top: 16px;
}

.room-card__price {
  display: inline-flex;
  align-items: baseline;
  gap: 5px;
}

.room-card__amount {
  font-size: 1.05rem;
  font-weight: 700;
  color: #efbf04;
}

.room-card__unit {
  font-size: 0.78rem;
  color: #94a3b8;
}

.room-card__cta {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: transparent;
  border: none;
  padding: 4px 2px;
  color: #e5b45c;
  font-family: var(--font-sans);
  font-size: 0.82rem;
  font-weight: 600;
  cursor: pointer;
  transition: color 0.16s ease, gap 0.16s ease;
}

.room-card__cta:hover {
  color: #efbf04;
  gap: 8px;
}

/* 4. Amenities & About */
.experience-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 48px;
  align-items: start;
}

.amenities-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 14px;
}

.amenity-card {
  background-color: #0d1630;
  border: 1px solid #1e2e52;
  border-radius: 12px;
  padding: 24px 16px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 12px;
  text-align: center;
  transition: border-color 0.2s ease, background-color 0.2s ease;
}

.amenity-card:hover {
  border-color: rgba(229, 180, 92, 0.5);
  background-color: #101b38;
}

.amenity-card__icon {
  color: #e5b45c;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.amenity-card__label {
  font-family: var(--font-sans);
  font-size: 0.85rem;
  font-weight: 500;
  color: #e2e8f0;
  margin: 0;
}

.about-media {
  border-radius: 14px;
  overflow: hidden;
  border: 1px solid #1e2e52;
  aspect-ratio: 16 / 9;
  margin-bottom: 24px;
}

.about-media__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  display: block;
}

.about-col__heading {
  margin-bottom: 14px;
}

.about-col__text {
  font-size: 0.94rem;
  line-height: 1.7;
  color: #a0aec0;
  max-width: 500px;
  margin: 0 0 20px;
}

/* 5. Contact & Reservation Inquiry */
.contact-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 44px;
  align-items: start;
}

.contact-list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 20px;
}

.contact-list__item {
  display: flex;
  align-items: center;
  gap: 16px;
}

.contact-list__badge {
  width: 40px;
  height: 40px;
  border-radius: 9999px;
  background-color: #e5b45c;
  color: #080d1a;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.contact-list__text {
  display: block;
  font-size: 0.94rem;
  color: #e2e8f0;
  line-height: 1.45;
}

.contact-list__text--sub {
  color: #cbd5e1;
}

.inquiry-card {
  background-color: #0d1630;
  border: 1px solid #1e2e52;
  border-radius: 14px;
  padding: 28px 22px;
}

.inquiry-card__title {
  font-family: var(--font-display);
  font-size: 1.8rem;
  font-weight: 500;
  color: #f8fafc;
  margin: 0 0 22px;
}

.inquiry-form__grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 16px;
  margin-bottom: 22px;
}

.inquiry-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.inquiry-label {
  font-size: 0.78rem;
  font-weight: 500;
  color: #cbd5e1;
}

.inquiry-req {
  color: #ef6c6c;
}

.inquiry-input {
  width: 100%;
  background-color: #101b38;
  border: 1px solid #263552;
  border-radius: 8px;
  padding: 11px 13px;
  color: #f8fafc;
  font-family: var(--font-sans);
  font-size: 0.875rem;
  outline: none;
  box-sizing: border-box;
  transition: border-color 0.16s ease, box-shadow 0.16s ease;
}

.inquiry-input::placeholder {
  color: #64748b;
}

.inquiry-input:focus {
  border-color: #e5b45c;
  box-shadow: 0 0 0 2px rgba(229, 180, 92, 0.18);
}

.inquiry-input.is-invalid {
  border-color: #f87171;
}

.inquiry-select {
  cursor: pointer;
}

.inquiry-select option {
  background-color: #0d1630;
  color: #f8fafc;
}

.inquiry-dates-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
}

.inquiry-input--date {
  color-scheme: dark;
  padding-left: 10px;
  padding-right: 10px;
}

.inquiry-textarea {
  resize: vertical;
  min-height: 82px;
}

.inquiry-error {
  font-size: 0.72rem;
  color: #fca5a5;
}

.inquiry-submit {
  width: 100%;
  padding: 13px 24px;
}

.inquiry-success {
  border: 1px solid rgba(229, 180, 92, 0.45);
  background-color: rgba(229, 180, 92, 0.08);
  border-radius: 10px;
  padding: 24px;
}

.inquiry-success__header {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 10px;
}

.inquiry-success__icon {
  color: #e5b45c;
}

.inquiry-success__title {
  font-family: var(--font-display);
  font-size: 1.5rem;
  font-weight: 500;
  color: #f8fafc;
  margin: 0;
}

.inquiry-success__text {
  font-size: 0.9rem;
  line-height: 1.65;
  color: #cbd5e1;
  margin: 0 0 16px;
}

/* 6. Footer */
.landing-footer {
  background-color: #060a14;
  border-top: 1px solid #1e2e52;
  padding: 44px 0;
}

.landing-footer__grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 32px;
}

.landing-footer__tagline {
  font-size: 0.85rem;
  color: #94a3b8;
  margin: 10px 0 0;
}

.landing-footer__heading {
  font-family: var(--font-sans);
  font-size: 0.85rem;
  font-weight: 600;
  color: #f8fafc;
  margin: 0 0 12px;
}

.landing-footer__list {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.landing-footer__link {
  color: #94a3b8;
  text-decoration: none;
  font-size: 0.82rem;
  transition: color 0.16s ease;
}

.landing-footer__link:hover {
  color: #e5b45c;
}

.landing-footer__social-col {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.landing-footer__socials {
  display: flex;
  align-items: center;
  gap: 12px;
}

.landing-social-link {
  color: #94a3b8;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: color 0.16s ease;
}

.landing-social-link:hover {
  color: #e5b45c;
}

.landing-footer__copy {
  font-size: 0.75rem;
  color: #64748b;
  margin: 0;
}

/* Responsive Breakpoints */
@media (min-width: 640px) {
  .amenities-grid {
    grid-template-columns: repeat(3, 1fr);
  }

  .inquiry-form__grid {
    grid-template-columns: 1fr 1fr;
  }

  .inquiry-card {
    padding: 32px;
  }

  .landing-footer__grid {
    grid-template-columns: repeat(2, 1fr);
  }
}

@media (min-width: 960px) {
  .landing-nav-links,
  .landing-nav-actions {
    display: flex;
  }

  .landing-mobile-toggle,
  .landing-mobile-menu {
    display: none;
  }

  .landing-hero {
    min-height: 700px;
  }

  .availability-bar {
    grid-template-columns: repeat(4, minmax(0, 1fr)) auto;
    gap: 0;
    padding: 12px 14px;
    align-items: center;
  }

  .availability-field {
    border: none;
    border-right: 1px solid #1e2e52;
    border-radius: 0;
    background: transparent;
    padding: 6px 16px;
  }

  .availability-field--last {
    border-right: none;
  }

  .availability-bar__submit {
    width: auto;
    margin-left: 8px;
  }

  .rooms-grid {
    grid-template-columns: repeat(3, 1fr);
  }

  .experience-grid {
    grid-template-columns: 1fr 1.05fr;
    gap: 48px;
    align-items: center;
  }

  .contact-grid {
    grid-template-columns: 0.78fr 1.22fr;
    gap: 0;
  }

  .contact-info-col {
    padding-right: 48px;
  }

  .inquiry-col {
    padding-left: 48px;
    border-left: 1px solid #1e2e52;
  }

  .landing-footer__grid {
    grid-template-columns: 1.4fr 1fr 1fr 1fr 1.2fr;
    gap: 0;
    align-items: start;
  }

  .landing-footer__brand {
    padding-right: 28px;
  }

  .landing-footer__col {
    padding: 0 28px;
    border-left: 1px solid #1e2e52;
    min-height: 108px;
  }

  .landing-footer__social-col {
    padding-left: 28px;
    border-left: 1px solid #1e2e52;
    align-items: flex-end;
    text-align: right;
    min-height: 108px;
    justify-content: center;
  }
}
</style>
