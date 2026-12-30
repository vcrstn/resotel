<template>
  <div ref="landingPageRef" class="landing-page">
    <!-- 1. Sticky Navbar -->
    <header class="landing-navbar" :class="{ 'is-scrolled': isScrolled }">
      <div class="landing-navbar__inner">
        <a
          href="#top"
          class="landing-brand landing-brand--stacked"
          aria-label="Resotel Home"
          @click.prevent="handleNavClick('top')"
        >
          <ResotelLogo
            :compact="true"
            :stacked="false"
            :show-tagline="false"
            :icon-size="32"
            class="landing-brand__crest"
          />
          <span class="landing-brand__wordmark">RESOTEL</span>
          <span class="landing-brand__tagline">Stay. Relax. Reconnect.</span>
        </a>

        <nav class="landing-nav-links" aria-label="Primary navigation">
          <a
            v-for="link in navLinks"
            :key="link.target"
            :href="`#${link.target}`"
            class="landing-nav-link"
            :class="{ 'is-active': activeNav === link.target }"
            :aria-current="activeNav === link.target ? 'location' : undefined"
            @click.prevent="handleNavClick(link.target)"
          >
            {{ link.label }}
          </a>
        </nav>

        <div class="landing-nav-right">
          <router-link to="/login" class="landing-btn landing-btn--staff-pill landing-btn--pill">
            Staff Login
          </router-link>

          <button
            type="button"
            class="landing-btn landing-btn--gold landing-btn--pill landing-btn--nav"
            @click="scrollToSection('inquiry')"
          >
            <span>Reserve Now</span>
            <v-icon icon="mdi-chevron-right" size="16" />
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
            :class="{ 'is-active': activeNav === link.target }"
            @click.prevent="handleMobileNav(link.target)"
          >
            {{ link.label }}
          </a>
          <div class="landing-mobile-menu__actions">
            <router-link
              to="/login"
              class="landing-btn landing-btn--outline landing-btn--pill"
              @click="mobileMenuOpen = false"
            >
              Staff Login
            </router-link>
            <button
              type="button"
              class="landing-btn landing-btn--gold landing-btn--pill"
              @click="handleMobileNav('inquiry')"
            >
              <span>Reserve Now</span>
              <v-icon icon="mdi-chevron-right" size="16" />
            </button>
          </div>
        </div>
      </div>
    </header>

    <main id="top">
      <!-- 2. Full-Viewport Editorial Hero Section -->
      <section class="landing-hero">
        <div class="landing-hero__slides" aria-hidden="true">
          <img
            v-for="(slide, index) in heroSlides"
            :key="slide.id"
            :src="slide.src"
            :alt="slide.alt"
            class="landing-hero__bg"
            :class="{ 'is-active': activeSlide === index }"
            :fetchpriority="index === 0 ? 'high' : 'auto'"
            decoding="async"
          />
        </div>
        <div class="landing-hero__scrim" aria-hidden="true" />

        <div class="landing-hero__inner">
          <div class="landing-hero__copy">
            <h1 class="landing-hero__headline hero-reveal hero-reveal--headline">
              <span class="hero-reveal--line">
                <span class="hero-reveal--word">Stay.</span>{{ ' ' }}<span class="hero-reveal--word">Relax.</span>
              </span>
              <span class="hero-reveal--line">
                <em class="landing-hero__accent hero-reveal--word">Reconnect.</em>
              </span>
            </h1>

            <span class="landing-hero__rule hero-reveal hero-reveal--rule" aria-hidden="true" />

            <p class="landing-hero__subtext hero-reveal hero-reveal--subtext">
              An exceptional stay, thoughtfully designed around you.
            </p>

            <div class="landing-hero__actions hero-reveal hero-reveal--actions">
              <button
                type="button"
                class="landing-btn landing-btn--gold landing-btn--pill landing-btn--hero"
                @click="scrollToSection('rooms')"
              >
                <span>Discover Our Rooms</span>
                <v-icon icon="mdi-chevron-right" size="18" />
              </button>
              <button
                type="button"
                class="landing-btn landing-btn--outline-hero landing-btn--pill landing-btn--hero"
                @click="scrollToSection('about')"
              >
                <span>Explore Resotel</span>
                <v-icon icon="mdi-chevron-right" size="18" />
              </button>
            </div>
          </div>
        </div>

        <!-- Right-Edge Minimalist Circular Next Slide Button -->
        <button
          v-if="heroSlides.length > 1"
          type="button"
          class="hero-next-btn"
          aria-label="Next slide"
          @mouseenter="isSlideHovered = true"
          @mouseleave="isSlideHovered = false"
          @keydown.left.prevent="prevHeroSlide"
          @keydown.right.prevent="nextHeroSlide"
          @click="nextHeroSlide"
        >
          <svg
            width="20"
            height="20"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
          >
            <path d="m9 18 6-6-6-6" />
          </svg>
        </button>

        <!-- Bottom-Center Mouse Scroll Indicator -->
        <button
          type="button"
          class="hero-scroll-indicator"
          aria-label="Scroll to Our Rooms and Suites"
          @click="scrollToSection('rooms')"
        >
          <span class="hero-scroll-indicator__line" aria-hidden="true" />
          <span class="hero-scroll-indicator__mouse" aria-hidden="true">
            <span class="hero-scroll-indicator__wheel" />
          </span>
        </button>

        <!-- Bottom-Right Interactive Slide Indicator Bars -->
        <div
          class="hero-slide-indicators"
          role="group"
          aria-label="Hero background slideshow controls"
          @mouseenter="isSlideHovered = true"
          @mouseleave="isSlideHovered = false"
        >
          <button
            v-for="(slide, index) in heroSlides"
            :key="slide.id"
            type="button"
            class="hero-slide-btn"
            :class="{ 'is-active': activeSlide === index }"
            :aria-label="`Go to slide ${index + 1}`"
            :aria-pressed="activeSlide === index"
            @click="selectHeroSlide(index)"
          >
            <span class="hero-slide-bar" aria-hidden="true" />
          </button>
        </div>
      </section>

      <!-- 3. Editorial Rooms & Suites (#rooms) -->
      <section id="rooms" class="landing-section landing-section--rooms">
        <div class="landing-container">
          <div class="rooms-editorial-header">
            <div class="rooms-editorial-header__left">
              <span class="section-eyebrow">ACCOMMODATIONS</span>
              <h2 class="section-heading rooms-editorial-header__title">
                Our Rooms &amp; <em class="rooms-editorial-header__italic">Suites</em>
              </h2>
            </div>
            <p class="rooms-editorial-header__lead">
              Thoughtfully appointed spaces where warm daylight, natural marble, and quiet comfort meet.
            </p>
          </div>

          <div class="rooms-editorial-stack">
            <!-- 01 · Deluxe Room (Asymmetrical Wide Left / Copy Right) -->
            <article class="room-feature room-feature--deluxe">
              <div
                class="room-feature__media room-feature__media--wide"
                role="button"
                tabindex="0"
                :aria-label="`View full preview of ${rooms[0].name}`"
                @click="openRoomLightbox(rooms[0], $event)"
                @keydown.enter.prevent="openRoomLightbox(rooms[0], $event)"
                @keydown.space.prevent="openRoomLightbox(rooms[0], $event)"
              >
                <img
                  :src="rooms[0].image"
                  :alt="rooms[0].alt"
                  class="room-feature__img"
                  loading="lazy"
                  decoding="async"
                />
                <span class="room-feature__expand-hint" aria-hidden="true">
                  <v-icon icon="mdi-arrow-expand" size="16" />
                </span>
              </div>
              <div class="room-feature__content">
                <div class="room-feature__meta-row">
                  <span class="room-feature__index">{{ rooms[0].index }}</span>
                  <span class="room-feature__divider" aria-hidden="true" />
                  <span class="room-feature__kicker">{{ rooms[0].kicker }}</span>
                </div>
                <h3 class="room-feature__title">{{ rooms[0].name }}</h3>
                <p class="room-feature__desc">{{ rooms[0].description }}</p>
                <div class="room-feature__action">
                  <button
                    type="button"
                    class="room-editorial-cta"
                    @click="inquireForRoom(rooms[0].name)"
                  >
                    <span>Inquire Now</span>
                    <v-icon icon="mdi-arrow-right" size="16" />
                  </button>
                </div>
              </div>
            </article>

            <!-- 02 · Executive Suite (Asymmetrical Copy Left / Tall Portrait Right) -->
            <article class="room-feature room-feature--executive">
              <div class="room-feature__content">
                <div class="room-feature__meta-row">
                  <span class="room-feature__index">{{ rooms[1].index }}</span>
                  <span class="room-feature__divider" aria-hidden="true" />
                  <span class="room-feature__kicker">{{ rooms[1].kicker }}</span>
                </div>
                <h3 class="room-feature__title">{{ rooms[1].name }}</h3>
                <p class="room-feature__desc">{{ rooms[1].description }}</p>
                <div class="room-feature__action">
                  <button
                    type="button"
                    class="room-editorial-cta"
                    @click="inquireForRoom(rooms[1].name)"
                  >
                    <span>Inquire Now</span>
                    <v-icon icon="mdi-arrow-right" size="16" />
                  </button>
                </div>
              </div>
              <div
                class="room-feature__media room-feature__media--portrait"
                role="button"
                tabindex="0"
                :aria-label="`View full preview of ${rooms[1].name}`"
                @click="openRoomLightbox(rooms[1], $event)"
                @keydown.enter.prevent="openRoomLightbox(rooms[1], $event)"
                @keydown.space.prevent="openRoomLightbox(rooms[1], $event)"
              >
                <img
                  :src="rooms[1].image"
                  :alt="rooms[1].alt"
                  class="room-feature__img"
                  loading="lazy"
                  decoding="async"
                />
                <span class="room-feature__expand-hint" aria-hidden="true">
                  <v-icon icon="mdi-arrow-expand" size="16" />
                </span>
              </div>
            </article>

            <!-- 03 · Presidential Suite (Full-Width Panoramic Showcase + Editorial Split Caption) -->
            <article class="room-feature room-feature--presidential">
              <div
                class="room-feature__media room-feature__media--panoramic"
                role="button"
                tabindex="0"
                :aria-label="`View full preview of ${rooms[2].name}`"
                @click="openRoomLightbox(rooms[2], $event)"
                @keydown.enter.prevent="openRoomLightbox(rooms[2], $event)"
                @keydown.space.prevent="openRoomLightbox(rooms[2], $event)"
              >
                <img
                  :src="rooms[2].image"
                  :alt="rooms[2].alt"
                  class="room-feature__img"
                  loading="lazy"
                  decoding="async"
                />
                <span class="room-feature__expand-hint" aria-hidden="true">
                  <v-icon icon="mdi-arrow-expand" size="16" />
                </span>
              </div>
              <div class="room-feature__caption-grid">
                <div class="room-feature__caption-left">
                  <div class="room-feature__meta-row">
                    <span class="room-feature__index">{{ rooms[2].index }}</span>
                    <span class="room-feature__divider" aria-hidden="true" />
                    <span class="room-feature__kicker">{{ rooms[2].kicker }}</span>
                  </div>
                  <h3 class="room-feature__title room-feature__title--large">{{ rooms[2].name }}</h3>
                </div>
                <div class="room-feature__caption-right">
                  <p class="room-feature__desc">{{ rooms[2].description }}</p>
                  <div class="room-feature__action">
                    <button
                      type="button"
                      class="room-editorial-cta"
                      @click="inquireForRoom(rooms[2].name)"
                    >
                      <span>Inquire Now</span>
                      <v-icon icon="mdi-arrow-right" size="16" />
                    </button>
                  </div>
                </div>
              </div>
            </article>
          </div>
        </div>
      </section>

      <!-- 4. Amenities / Experiences (#amenities) -->
      <section id="amenities" class="landing-section landing-section--experiences">
        <div class="landing-container">
          <div class="experiences-header">
            <div class="experiences-header__left">
              <span class="experiences-eyebrow">EXPERIENCES</span>
              <h2 class="experiences-heading">The Art of a Better Stay.</h2>
            </div>
            <p class="experiences-header__lead">
              Discover the experiences and thoughtful amenities that make every stay at Resotel memorable.
            </p>
          </div>

          <!-- Prominent Photographic Feature 01: Swimming Pool -->
          <article class="experience-hero-feature">
            <div class="experience-media experience-media--hero">
              <img
                :src="featuredAmenities[0].image"
                :alt="featuredAmenities[0].alt"
                class="experience-media__img experience-media__img--pool"
                loading="lazy"
                decoding="async"
              />
            </div>
            <div class="experience-hero-feature__caption">
              <div class="experience-hero-feature__title-col">
                <div class="experience-meta-row">
                  <span class="experience-meta-row__index">{{ featuredAmenities[0].index }}</span>
                  <span class="experience-meta-row__line" aria-hidden="true" />
                  <span class="experience-meta-row__kicker">{{ featuredAmenities[0].kicker }}</span>
                </div>
                <h3 class="experience-feature-title experience-feature-title--large">
                  {{ featuredAmenities[0].name }}
                </h3>
              </div>
              <p class="experience-feature-desc">
                {{ featuredAmenities[0].description }}
              </p>
            </div>
          </article>

          <!-- Asymmetric Photographic Pair: 02 Fine Dining & 03 Spa & Wellness -->
          <div class="experience-pair">
            <article class="experience-secondary experience-secondary--dining">
              <div class="experience-media experience-media--dining">
                <img
                  :src="featuredAmenities[1].image"
                  :alt="featuredAmenities[1].alt"
                  class="experience-media__img experience-media__img--dining"
                  loading="lazy"
                  decoding="async"
                />
              </div>
              <div class="experience-secondary__body">
                <div class="experience-meta-row">
                  <span class="experience-meta-row__index">{{ featuredAmenities[1].index }}</span>
                  <span class="experience-meta-row__line" aria-hidden="true" />
                  <span class="experience-meta-row__kicker">{{ featuredAmenities[1].kicker }}</span>
                </div>
                <h3 class="experience-feature-title">{{ featuredAmenities[1].name }}</h3>
                <p class="experience-feature-desc">{{ featuredAmenities[1].description }}</p>
              </div>
            </article>

            <article class="experience-secondary experience-secondary--spa">
              <div class="experience-media experience-media--spa">
                <img
                  :src="featuredAmenities[2].image"
                  :alt="featuredAmenities[2].alt"
                  class="experience-media__img experience-media__img--spa"
                  loading="lazy"
                  decoding="async"
                />
              </div>
              <div class="experience-secondary__body">
                <div class="experience-meta-row">
                  <span class="experience-meta-row__index">{{ featuredAmenities[2].index }}</span>
                  <span class="experience-meta-row__line" aria-hidden="true" />
                  <span class="experience-meta-row__kicker">{{ featuredAmenities[2].kicker }}</span>
                </div>
                <h3 class="experience-feature-title">{{ featuredAmenities[2].name }}</h3>
                <p class="experience-feature-desc">{{ featuredAmenities[2].description }}</p>
              </div>
            </article>
          </div>

          <!-- Editorial Supporting Amenities: Fitness Center, Complimentary Wi-Fi, 24/7 Guest Services -->
          <div class="experience-essentials" aria-label="Additional hotel amenities">
            <article
              v-for="item in supportingAmenities"
              :key="item.name"
              class="experience-essential"
            >
              <div class="experience-essential__top">
                <span class="experience-essential__index">{{ item.index }}</span>
                <v-icon
                  :icon="item.icon"
                  size="20"
                  class="experience-essential__icon"
                  aria-hidden="true"
                />
              </div>
              <h3 class="experience-essential__title">{{ item.name }}</h3>
              <p class="experience-essential__desc">{{ item.description }}</p>
            </article>
          </div>
        </div>
      </section>

      <!-- 4b. About Resotel — Inline 2-Slide Horizontal Carousel (#about) -->
      <section id="about" class="landing-section landing-section--about">
        <!-- Left-Edge Minimalist Circular Back Button (Slide 2) -->
        <Transition name="about-prev-fade">
          <button
            v-if="aboutSlideIndex === 1"
            type="button"
            class="about-prev-btn"
            aria-label="Back to About Resotel"
            @click="aboutSlideIndex = 0"
          >
            <svg
              width="20"
              height="20"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              stroke-linecap="round"
              stroke-linejoin="round"
              aria-hidden="true"
            >
              <path d="m15 18-6-6 6-6" />
            </svg>
          </button>
        </Transition>

        <div class="landing-container">
          <div
            class="about-carousel"
            role="region"
            aria-roledescription="carousel"
            aria-label="About Resotel"
          >
            <div
              class="about-carousel__track"
              :style="{ transform: `translateX(-${aboutSlideIndex * 50}%)` }"
            >
              <!-- Slide 1: More Than Just a Stay. -->
              <div class="about-slide" :aria-hidden="aboutSlideIndex !== 0">
                <div class="about-grid">
                  <div class="about-media">
                    <img
                      :src="aboutLobbyImg"
                      alt="Sunlit Resotel grand hotel lobby with warm timber columns, marble reception desk, chandelier, and lounge seating"
                      class="about-media__img"
                      loading="lazy"
                      decoding="async"
                    />
                  </div>

                  <div class="about-col">
                    <span class="about-eyebrow">ABOUT RESOTEL</span>
                    <h2 class="about-col__heading">More Than Just a Stay.</h2>
                    <span class="about-col__rule" aria-hidden="true" />
                    <p class="about-col__text">
                      At Resotel, we believe in creating memorable experiences. From luxurious
                      accommodations to world-class service, every moment here is designed for your
                      comfort.
                    </p>
                    <button
                      type="button"
                      class="about-story-cta"
                      :tabindex="aboutSlideIndex === 0 ? 0 : -1"
                      @click="aboutSlideIndex = 1"
                    >
                      <span>Discover Our Story</span>
                      <v-icon icon="mdi-arrow-right" size="16" />
                    </button>
                  </div>
                </div>
              </div>

              <!-- Slide 2: Our Story -->
              <div class="about-slide" :aria-hidden="aboutSlideIndex !== 1">
                <div class="about-grid about-grid--story">
                  <div class="about-col about-col--story">
                    <span class="about-eyebrow">OUR STORY</span>
                    <h2 class="about-col__heading about-col__heading--story">
                      Crafted for Comfort &amp; Quiet Elegance.
                    </h2>

                    <ul class="about-story-pillars">
                      <li
                        v-for="pillar in storyPillars"
                        :key="pillar.title"
                        class="about-story-pillar"
                      >
                        <v-icon
                          :icon="pillar.icon"
                          size="20"
                          class="about-story-pillar__icon"
                          aria-hidden="true"
                        />
                        <div>
                          <h3 class="about-story-pillar__title">{{ pillar.title }}</h3>
                          <p class="about-story-pillar__text">{{ pillar.text }}</p>
                        </div>
                      </li>
                    </ul>

                    <div class="about-story-actions">
                      <button
                        type="button"
                        class="landing-btn landing-btn--gold landing-btn--pill"
                        :tabindex="aboutSlideIndex === 1 ? 0 : -1"
                        @click="scrollToSection('rooms')"
                      >
                        <span>Explore Our Rooms</span>
                        <v-icon icon="mdi-arrow-right" size="16" />
                      </button>
                    </div>
                  </div>

                  <div class="about-media about-media--detail">
                    <img
                      :src="aboutLobbyImg"
                      alt="Architectural view of the Resotel marble reception desk and warm brass chandelier"
                      class="about-media__img about-media__img--detail"
                      loading="lazy"
                      decoding="async"
                    />
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Subtle Centered Slide Indicators -->
          <div
            class="about-carousel__indicators"
            role="group"
            aria-label="About Resotel slides"
          >
            <button
              type="button"
              class="about-indicator-btn"
              :class="{ 'is-active': aboutSlideIndex === 0 }"
              aria-label="Show About Resotel overview"
              :aria-pressed="aboutSlideIndex === 0"
              @click="aboutSlideIndex = 0"
            >
              <span class="about-indicator-bar" aria-hidden="true" />
            </button>
            <button
              type="button"
              class="about-indicator-btn"
              :class="{ 'is-active': aboutSlideIndex === 1 }"
              aria-label="Show Our Story highlights"
              :aria-pressed="aboutSlideIndex === 1"
              @click="aboutSlideIndex = 1"
            >
              <span class="about-indicator-bar" aria-hidden="true" />
            </button>
          </div>
        </div>
      </section>

      <!-- 5. Contact & Reservation Inquiry (#contact / #inquiry) -->
      <section id="contact" class="landing-section--contact-split">
        <!-- Left Half: Dark Midnight Navy (Get in Touch) -->
        <div class="contact-half contact-half--navy">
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
                  <a
                    v-if="item.href"
                    :href="item.href"
                    class="contact-list__text contact-list__link"
                  >
                    {{ item.value }}
                  </a>
                  <span v-else class="contact-list__text">{{ item.value }}</span>
                  <span v-if="item.sub" class="contact-list__text contact-list__text--sub">
                    {{ item.sub }}
                  </span>
                </div>
              </li>
            </ul>
          </div>
        </div>

        <!-- Right Half: Deluxe Room Photo Backdrop + Elevated Dark-Navy Inquiry Card -->
        <div id="inquiry" class="contact-half contact-half--photo">
          <img
            :src="deluxeRoomImg"
            alt=""
            aria-hidden="true"
            class="contact-half__bg"
            loading="lazy"
            decoding="async"
          />
          <div class="contact-half__scrim" aria-hidden="true" />

          <div ref="inquiryCardRef" class="inquiry-card" :style="inquiryCardStyle">
            <h3 v-if="!inquirySubmitted" class="inquiry-card__title">Reservation Inquiry</h3>

            <div v-if="inquirySubmitted" class="inquiry-success" role="status">
              <span class="inquiry-success__badge" aria-hidden="true">
                <v-icon icon="mdi-check" size="26" />
              </span>
              <h4 class="inquiry-success__title">Inquiry Received</h4>
              <p class="inquiry-success__text">
                Thank you, <strong>{{ inquirySubmittedSummary.fullName }}</strong>. Our reservations
                team will reach out to you shortly.
              </p>

              <dl class="inquiry-success__summary">
                <div v-if="inquirySubmittedSummary.reference" class="inquiry-success__row">
                  <dt class="inquiry-success__label">Reference</dt>
                  <dd class="inquiry-success__value inquiry-success__value--ref">
                    {{ inquirySubmittedSummary.reference }}
                  </dd>
                </div>
                <div class="inquiry-success__row">
                  <dt class="inquiry-success__label">Room</dt>
                  <dd class="inquiry-success__value">{{ inquirySubmittedSummary.roomType }}</dd>
                </div>
                <div class="inquiry-success__row">
                  <dt class="inquiry-success__label">Dates</dt>
                  <dd class="inquiry-success__value">
                    {{ formatInquiryDate(inquirySubmittedSummary.checkIn) }} –
                    {{ formatInquiryDate(inquirySubmittedSummary.checkOut) }}
                  </dd>
                </div>
                <div class="inquiry-success__row">
                  <dt class="inquiry-success__label">Email</dt>
                  <dd class="inquiry-success__value">{{ inquirySubmittedSummary.email }}</dd>
                </div>
              </dl>

              <button
                type="button"
                class="inquiry-success__btn"
                @click="resetInquiryForm"
              >
                <span>Send another inquiry</span>
                <v-icon icon="mdi-arrow-right" size="15" />
              </button>
            </div>

            <form v-else class="inquiry-form" novalidate @submit.prevent="handleSubmitInquiry">
              <!-- Honeypot field for basic automated spam filtering -->
              <div class="inquiry-honeypot" aria-hidden="true">
                <label for="inq-website">Website</label>
                <input
                  id="inq-website"
                  v-model="inquiry.website"
                  type="text"
                  name="website"
                  tabindex="-1"
                  autocomplete="off"
                />
              </div>

              <div class="inquiry-form__grid">
                <div class="inquiry-field">
                  <label for="inq-name" class="inquiry-label">
                    Full Name <span class="inquiry-req">*</span>
                  </label>
                  <input
                    id="inq-name"
                    v-model="inquiry.fullName"
                    type="text"
                    autocomplete="name"
                    maxlength="120"
                    placeholder="Enter your full name"
                    class="inquiry-input"
                    :class="{ 'is-invalid': errors.fullName }"
                    :aria-invalid="Boolean(errors.fullName)"
                    :aria-describedby="errors.fullName ? 'inq-name-error' : undefined"
                    @input="errors.fullName = ''"
                  />
                  <span v-if="errors.fullName" id="inq-name-error" class="inquiry-error" role="alert">
                    {{ errors.fullName }}
                  </span>
                </div>

                <div class="inquiry-field">
                  <label for="inq-email" class="inquiry-label">
                    Email <span class="inquiry-req">*</span>
                  </label>
                  <input
                    id="inq-email"
                    v-model="inquiry.email"
                    type="email"
                    autocomplete="email"
                    maxlength="160"
                    placeholder="Enter your email address"
                    class="inquiry-input"
                    :class="{ 'is-invalid': errors.email }"
                    :aria-invalid="Boolean(errors.email)"
                    :aria-describedby="errors.email ? 'inq-email-error' : undefined"
                    @input="errors.email = ''"
                  />
                  <span v-if="errors.email" id="inq-email-error" class="inquiry-error" role="alert">
                    {{ errors.email }}
                  </span>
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
                    :aria-invalid="Boolean(errors.roomType)"
                    :aria-describedby="errors.roomType ? 'inq-room-error' : undefined"
                    @change="errors.roomType = ''"
                  >
                    <option value="">Select a room type</option>
                    <option v-for="room in rooms" :key="room.name" :value="room.name">
                      {{ room.name }}
                    </option>
                  </select>
                  <span v-if="errors.roomType" id="inq-room-error" class="inquiry-error" role="alert">
                    {{ errors.roomType }}
                  </span>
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
                    :aria-invalid="Boolean(errors.guests)"
                    :aria-describedby="errors.guests ? 'inq-guests-error' : undefined"
                    @change="errors.guests = ''"
                  >
                    <option value="">Select number of guests</option>
                    <option v-for="option in guestOptions" :key="option" :value="option">
                      {{ option }}
                    </option>
                  </select>
                  <span v-if="errors.guests" id="inq-guests-error" class="inquiry-error" role="alert">
                    {{ errors.guests }}
                  </span>
                </div>

                <div class="inquiry-field inquiry-field--full">
                  <span id="inq-dates-label" class="inquiry-label">
                    Preferred Check-in / Check-out <span class="inquiry-req">*</span>
                  </span>
                  <div class="inquiry-dates-row" role="group" aria-labelledby="inq-dates-label">
                    <label class="inquiry-date-field">
                      <span class="inquiry-sublabel">Check-in</span>
                      <input
                        id="inq-checkin"
                        v-model="inquiry.checkIn"
                        type="date"
                        :min="todayIso"
                        aria-label="Preferred check-in date"
                        class="inquiry-input inquiry-input--date"
                        :class="{ 'is-invalid': errors.dates }"
                        :aria-invalid="Boolean(errors.dates)"
                        :aria-describedby="errors.dates ? 'inq-dates-error' : undefined"
                        @change="errors.dates = ''"
                      />
                    </label>
                    <label class="inquiry-date-field">
                      <span class="inquiry-sublabel">Check-out</span>
                      <input
                        id="inq-checkout"
                        v-model="inquiry.checkOut"
                        type="date"
                        :min="inquiry.checkIn || todayIso"
                        aria-label="Preferred check-out date"
                        class="inquiry-input inquiry-input--date"
                        :class="{ 'is-invalid': errors.dates }"
                        :aria-invalid="Boolean(errors.dates)"
                        :aria-describedby="errors.dates ? 'inq-dates-error' : undefined"
                        @change="errors.dates = ''"
                      />
                    </label>
                  </div>
                  <span v-if="errors.dates" id="inq-dates-error" class="inquiry-error" role="alert">
                    {{ errors.dates }}
                  </span>
                </div>

                <div class="inquiry-field inquiry-field--full">
                  <label for="inq-message" class="inquiry-label">Message (Optional)</label>
                  <textarea
                    id="inq-message"
                    v-model="inquiry.message"
                    rows="2"
                    maxlength="1000"
                    placeholder="Any special requests?"
                    class="inquiry-input inquiry-textarea"
                    :class="{ 'is-invalid': errors.message }"
                    :aria-invalid="Boolean(errors.message)"
                    :aria-describedby="errors.message ? 'inq-message-error' : undefined"
                    @input="errors.message = ''"
                  />
                  <span v-if="errors.message" id="inq-message-error" class="inquiry-error" role="alert">
                    {{ errors.message }}
                  </span>
                </div>
              </div>

              <div v-if="inquirySubmitError" class="inquiry-submit-error" role="alert">
                <v-icon icon="mdi-alert-circle-outline" size="16" class="flex-shrink-0" aria-hidden="true" />
                <span>{{ inquirySubmitError }}</span>
              </div>

              <button
                type="submit"
                class="landing-btn landing-btn--gold inquiry-submit"
                :disabled="isSubmittingInquiry"
              >
                <span>{{ isSubmittingInquiry ? 'Sending Inquiry...' : 'Send Inquiry' }}</span>
                <v-icon icon="mdi-arrow-right" size="16" />
              </button>
            </form>
          </div>
        </div>
      </section>
    </main>

    <!-- 6. Footer -->
    <footer class="landing-footer">
      <div class="landing-container landing-footer__grid">
        <div class="landing-footer__brand">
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
              :icon-size="34"
              class="landing-brand__crest"
            />
            <span class="landing-brand__wordmark">RESOTEL</span>
          </a>
          <p class="landing-footer__tagline">Stay. Relax. Reconnect.</p>
        </div>

        <div class="landing-footer__col">
          <h4 class="landing-footer__heading">Quick Links</h4>
          <ul class="landing-footer__list">
            <li v-for="link in footerQuickLinks" :key="link.target">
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
            <li v-for="(info, key) in infoContent" :key="key">
              <button
                type="button"
                class="landing-footer__link landing-footer__link--button"
                aria-haspopup="dialog"
                @click="openInfoDialog(key)"
              >
                {{ info.linkLabel }}
              </button>
            </li>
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
          <ul class="landing-footer__socials" aria-label="Resotel social channels">
            <li
              v-for="social in socialChannels"
              :key="social.label"
              class="landing-social-link"
              :title="social.label"
            >
              <v-icon :icon="social.icon" size="18" aria-hidden="true" />
              <span class="visually-hidden">{{ social.label }}</span>
            </li>
          </ul>
          <p class="landing-footer__copy">© 2026 RESOTEL. All rights reserved.</p>
        </div>
      </div>
    </footer>

    <!-- Guest Information Dialog (FAQs / Policies / Terms) -->
    <v-dialog
      v-model="infoDialogOpen"
      max-width="640"
      aria-labelledby="info-dialog-title"
    >
      <div v-if="activeInfo" class="lux-dialog" role="document">
        <div class="lux-dialog__header">
          <div class="lux-dialog__header-top">
            <div>
              <span class="section-eyebrow">GUEST SERVICES</span>
              <h2 id="info-dialog-title" class="lux-dialog__title">{{ activeInfo.title }}</h2>
            </div>
            <button
              type="button"
              class="lux-dialog__close"
              :aria-label="`Close ${activeInfo.title} dialog`"
              @click="infoDialogOpen = false"
            >
              <v-icon icon="mdi-close" size="20" />
            </button>
          </div>

          <div class="lux-dialog__tabs" role="tablist" aria-label="Guest Services sections">
            <button
              v-for="tab in infoTabs"
              :key="tab.key"
              type="button"
              role="tab"
              class="lux-dialog__tab"
              :class="{ 'is-active': activeInfoKey === tab.key }"
              :aria-selected="activeInfoKey === tab.key"
              @click="selectInfoTab(tab.key)"
            >
              {{ tab.label }}
            </button>
          </div>
        </div>

        <div class="lux-dialog__body" role="tabpanel">
          <p v-if="activeInfo.intro" class="lux-dialog__lead">{{ activeInfo.intro }}</p>

          <!-- FAQs: Interactive Editorial Accordion -->
          <div v-if="activeInfoKey === 'faqs'" class="faq-accordion">
            <div
              v-for="(item, index) in activeInfo.items"
              :key="item.heading"
              class="faq-accordion__item"
              :class="{ 'is-open': expandedFaqIndex === index }"
            >
              <button
                type="button"
                class="faq-accordion__trigger"
                :aria-expanded="expandedFaqIndex === index"
                :aria-controls="`faq-panel-${index}`"
                @click="toggleFaqItem(index)"
              >
                <span class="faq-accordion__question">{{ item.heading }}</span>
                <v-icon
                  icon="mdi-chevron-down"
                  size="18"
                  class="faq-accordion__chevron"
                  aria-hidden="true"
                />
              </button>
              <div
                v-show="expandedFaqIndex === index"
                :id="`faq-panel-${index}`"
                class="faq-accordion__panel"
              >
                <p class="faq-accordion__answer">{{ item.text }}</p>
              </div>
            </div>
          </div>

          <!-- Policies & Terms: Borderless Editorial Text Blocks -->
          <dl v-else class="info-list">
            <div v-for="item in activeInfo.items" :key="item.heading" class="info-list__item">
              <dt class="info-list__heading">{{ item.heading }}</dt>
              <dd class="info-list__text">{{ item.text }}</dd>
            </div>
          </dl>
        </div>

        <div class="lux-dialog__actions">
          <button
            type="button"
            class="landing-btn landing-btn--outline landing-btn--pill lux-dialog__btn"
            @click="infoDialogOpen = false"
          >
            Close
          </button>
          <button
            type="button"
            class="landing-btn landing-btn--gold landing-btn--pill lux-dialog__btn"
            @click="closeInfoAndGo('contact')"
          >
            <span>Contact Us</span>
            <v-icon icon="mdi-arrow-right" size="16" />
          </button>
        </div>
      </div>
    </v-dialog>

    <!-- Room Photography Lightbox Preview -->
    <Teleport to="body">
      <Transition name="room-lightbox">
        <div
          v-if="lightboxRoom"
          class="room-lightbox"
          role="dialog"
          aria-modal="true"
          :aria-label="`${lightboxRoom.name} image preview`"
          @click.self="closeRoomLightbox"
          @wheel.prevent
          @touchmove.prevent
        >
          <button
            ref="lightboxCloseBtnRef"
            type="button"
            class="room-lightbox__close"
            aria-label="Close room image preview"
            @click="closeRoomLightbox"
          >
            <v-icon icon="mdi-close" size="22" />
          </button>

          <figure class="room-lightbox__figure">
            <img
              :src="lightboxRoom.image"
              :alt="lightboxRoom.alt"
              class="room-lightbox__img"
            />
            <figcaption class="room-lightbox__caption">
              <span class="room-lightbox__caption-rule" aria-hidden="true" />
              <span class="room-lightbox__caption-name">{{ lightboxRoom.name }}</span>
            </figcaption>
          </figure>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount, nextTick } from 'vue'
import ResotelLogo from '@/components/common/ResotelLogo.vue'
import { useLandingAnimations } from '@/composables/useLandingAnimations'
import { submitPublicInquiry } from '@/services/inquiriesService'
import heroBg from '@/assets/hero-lobby.webp'
import heroTwilightSuiteImg from '@/assets/hero-twilight-suite.webp'
import heroTwilightPoolImg from '@/assets/hero-twilight-pool.webp'
import deluxeRoomImg from '@/assets/rooms/deluxe-room.webp'
import executiveSuiteImg from '@/assets/rooms/executive-suite.webp'
import presidentialSuiteImg from '@/assets/rooms/presidential-suite.webp'
import swimmingPoolImg from '@/assets/amenities/swimming-pool.webp'
import fineDiningImg from '@/assets/amenities/fine-dining.webp'
import spaWellnessImg from '@/assets/amenities/spa-wellness.webp'
import aboutLobbyImg from '@/assets/about/about-resotel.webp'

const heroSlides = [
  {
    id: 'lobby',
    src: heroBg,
    alt: 'Resotel luxury lobby illuminated at night with chandelier and reception desk',
  },
  {
    id: 'twilight-retreat',
    src: heroTwilightSuiteImg,
    alt: 'Resotel twilight suite overlooking the city skyline at dusk',
  },
  {
    id: 'twilight-pool',
    src: heroTwilightPoolImg,
    alt: 'Resotel luxury resort facade and glowing swimming pool at twilight',
  },
]

const navLinks = [
  { label: 'Home', target: 'top' },
  { label: 'Rooms & Suites', target: 'rooms' },
  { label: 'Experiences', target: 'amenities' },
  { label: 'About', target: 'about' },
  { label: 'Contact', target: 'contact' },
]

const footerQuickLinks = [
  { label: 'Rooms & Suites', target: 'rooms' },
  { label: 'Experiences', target: 'amenities' },
  { label: 'About', target: 'about' },
  { label: 'Contact', target: 'contact' },
]

const guestOptions = ['1 Guest', '2 Guests', '3 Guests', '4 Guests', '5+ Guests']

const rooms = [
  {
    index: '01',
    kicker: 'SIGNATURE SANCTUARY',
    name: 'Deluxe Room',
    description:
      'Bathed in natural daylight through tall city-view windows, this serene retreat pairs warm walnut paneling and a backlit marble accent wall with an inviting window-side lounge chair.',
    alt: 'Resotel Deluxe Room featuring warm wood paneling, backlit marble headboard wall, and sunlit city-view windows',
    image: deluxeRoomImg,
  },
  {
    index: '02',
    kicker: 'EXPANSIVE LIVING',
    name: 'Executive Suite',
    description:
      'Designed for unhurried stays, the suite flows from a sunlit champagne-toned living lounge and marble coffee table into a tranquil recessed sleeping alcove framed by warm timber and city views.',
    alt: 'Resotel Executive Suite with champagne lounge sofa, marble coffee table, and recessed sleeping area',
    image: executiveSuiteImg,
  },
  {
    index: '03',
    kicker: 'THE PINNACLE',
    name: 'Presidential Suite',
    description:
      'Crowned by a crystal chandelier and panoramic skyline windows, our flagship suite unites an expansive marble-floored lounge, quiet study nook, and serene sleeping quarters in one luminous space.',
    alt: 'Resotel Presidential Suite with crystal chandelier, panoramic city views, spacious living area, and bedroom',
    image: presidentialSuiteImg,
  },
]

const featuredAmenities = [
  {
    index: '01',
    kicker: 'OUTDOOR LEISURE',
    name: 'Swimming Pool',
    description: 'Relax and unwind beside our beautifully designed swimming pool.',
    alt: 'Resotel outdoor swimming pool bordered by sunlit stone architecture, tropical greenery, and poolside loungers at golden hour',
    image: swimmingPoolImg,
  },
  {
    index: '02',
    kicker: 'CULINARY',
    name: 'Fine Dining',
    description: 'Enjoy memorable dining experiences in an elegant and welcoming atmosphere.',
    alt: 'Resotel fine dining room with crisp white table linens, fresh hydrangea centerpieces, warm brass chandeliers, and floor-to-ceiling windows',
    image: fineDiningImg,
  },
  {
    index: '03',
    kicker: 'RESTORATION',
    name: 'Spa & Wellness',
    description: 'Take time to recharge with a peaceful and relaxing wellness experience.',
    alt: 'Resotel serene spa treatment suite with warm timber walls, natural daylight, orchids, and candlelight',
    image: spaWellnessImg,
  },
]

const supportingAmenities = [
  {
    index: '04',
    name: 'Fitness Center',
    icon: 'mdi-dumbbell',
    description: 'Maintain your daily workout routine in a dedicated fitness space on the property.',
  },
  {
    index: '05',
    name: 'Complimentary Wi-Fi',
    icon: 'mdi-wifi',
    description: 'Stay effortlessly connected with complimentary wireless internet throughout the property.',
  },
  {
    index: '06',
    name: '24/7 Guest Services',
    icon: 'mdi-room-service-outline',
    description: 'Receive attentive assistance and responsive guest support whenever you need it.',
  },
]

const socialChannels = [
  { label: 'Facebook', icon: 'mdi-facebook' },
  { label: 'Instagram', icon: 'mdi-instagram' },
  { label: 'X', icon: 'mdi-twitter' },
  { label: 'YouTube', icon: 'mdi-youtube' },
]

// Story pillars only reference offerings already presented on this page
const storyPillars = [
  {
    icon: 'mdi-bed-king-outline',
    title: 'Thoughtful Accommodations',
    text: 'From our Deluxe Room to the Presidential Suite, each space is designed for rest and quiet elegance.',
  },
  {
    icon: 'mdi-spa-outline',
    title: 'Curated Amenities',
    text: 'Swimming pool, fine dining, spa and wellness, a fitness center, and complimentary Wi-Fi.',
  },
  {
    icon: 'mdi-room-service-outline',
    title: 'Attentive Service',
    text: 'Our front desk is available 24/7 to help make every stay comfortable.',
  },
]

// Neutral guest information; detailed policies require confirmation by hotel management
const infoContent = {
  faqs: {
    linkLabel: 'FAQs',
    title: 'Frequently Asked Questions',
    intro: 'Quick answers to common questions about planning your stay at Resotel.',
    items: [
      {
        heading: 'How do I request a reservation?',
        text: 'Use the Reservation Inquiry form on this page to share your preferred room, dates, and number of guests. An inquiry is a request only and is not a confirmed booking.',
      },
      {
        heading: 'How can I check room rates and availability?',
        text: 'Current nightly rates in Philippine Peso (₱) and room availability are confirmed directly by our reservations team once you submit a Reservation Inquiry.',
      },
      {
        heading: 'What are the check-in and check-out times?',
        text: 'Check-in and check-out times are confirmed by our front desk when your reservation is finalized.',
      },
      {
        heading: 'How can I reach the hotel?',
        text: 'Our front desk is available 24/7. You may also use the contact details listed in the Get in Touch section.',
      },
    ],
  },
  policies: {
    linkLabel: 'Policies',
    title: 'Hotel Policies',
    intro: 'Key guidance regarding reservations, payments, and guest stays at Resotel.',
    items: [
      {
        heading: 'Reservations & Cancellations',
        text: 'Reservation, modification, and cancellation terms will be provided by our reservations team when your booking is confirmed.',
      },
      {
        heading: 'Payments',
        text: 'Accepted payment methods and deposit requirements will be confirmed with your reservation.',
      },
      {
        heading: 'Guest Conduct & House Rules',
        text: 'House rules, including guidance on smoking, pets, and visitors, will be shared upon confirmation.',
      },
    ],
  },
  terms: {
    linkLabel: 'Terms & Conditions',
    title: 'Terms & Conditions',
    intro: 'These general notes describe how information on this website should be understood.',
    items: [
      {
        heading: 'Website Information',
        text: 'Room descriptions, imagery, and amenity details on this page are provided for general information and may change without prior notice.',
      },
      {
        heading: 'Reservation Inquiries',
        text: 'Submitting an inquiry does not create a confirmed reservation. A reservation is only confirmed once our team has verified availability with you.',
      },
      {
        heading: 'Personal Information',
        text: 'Details you share in the inquiry form are used only to respond to your request.',
      },
    ],
  },
}

const infoTabs = [
  { key: 'faqs', label: 'FAQs' },
  { key: 'policies', label: 'Policies' },
  { key: 'terms', label: 'Terms & Conditions' },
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
    href: 'tel:+639123456789',
  },
  {
    label: 'Email',
    icon: 'mdi-email-outline',
    value: 'hello@resotel.com',
    href: 'mailto:hello@resotel.com',
  },
  {
    label: 'Front Desk',
    icon: 'mdi-clock-outline',
    value: 'Front Desk: 24/7',
  },
]

const landingPageRef = ref(null)
const todayIso = getManilaIsoDate()

const isScrolled = ref(false)
const activeNav = ref('top')
const mobileMenuOpen = ref(false)
const activeSlide = ref(0)
const isSlideHovered = ref(false)
const isAutoplayPausedByUser = ref(false)
let slideTimerId = null
const aboutSlideIndex = ref(0)
const { replaySection } = useLandingAnimations(landingPageRef, { aboutSlideIndex })
const infoDialogOpen = ref(false)
const activeInfoKey = ref('')
const expandedFaqIndex = ref(0)
const activeInfo = computed(() => infoContent[activeInfoKey.value] || null)
const lightboxRoom = ref(null)
const lightboxCloseBtnRef = ref(null)
let lastLightboxTrigger = null
let previousBodyOverflow = ''
let previousHtmlOverflow = ''

/**
 * Return today's calendar date (YYYY-MM-DD) in Asia/Manila, independent of the
 * visitor's device timezone, so the minimum selectable date matches the hotel's local day.
 */
function formatInquiryDate(isoDate) {
  if (!isoDate || typeof isoDate !== 'string') return ''
  const [year, month, day] = isoDate.split('-').map(Number)
  if (!year || !month || !day) return isoDate
  return new Intl.DateTimeFormat('en-US', {
    month: 'short',
    day: 'numeric',
    year: 'numeric',
  }).format(new Date(year, month - 1, day))
}

function getManilaIsoDate(date = new Date()) {
  const parts = new Intl.DateTimeFormat('en-US', {
    timeZone: 'Asia/Manila',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(date)
  const pick = (type) => parts.find((part) => part.type === type)?.value
  return `${pick('year')}-${pick('month')}-${pick('day')}`
}

function openInfoDialog(key) {
  activeInfoKey.value = key
  if (key === 'faqs') {
    expandedFaqIndex.value = 0
  }
  infoDialogOpen.value = true
}

function selectInfoTab(key) {
  activeInfoKey.value = key
  if (key === 'faqs') {
    expandedFaqIndex.value = 0
  }
}

function toggleFaqItem(index) {
  expandedFaqIndex.value = expandedFaqIndex.value === index ? -1 : index
}

async function closeInfoAndGo(target) {
  infoDialogOpen.value = false
  await nextTick()
  scrollToSection(target)
}

const inquiry = reactive({
  fullName: '',
  email: '',
  roomType: '',
  checkIn: '',
  checkOut: '',
  guests: '',
  message: '',
  website: '',
})

const errors = reactive({
  fullName: '',
  email: '',
  roomType: '',
  dates: '',
  guests: '',
  message: '',
})

const inquirySubmitted = ref(false)
const isSubmittingInquiry = ref(false)
const inquirySubmitError = ref('')
const inquiryCardRef = ref(null)
const inquiryCardLockedHeight = ref(0)
const inquiryCardStyle = computed(() =>
  inquirySubmitted.value && inquiryCardLockedHeight.value > 0
    ? { minHeight: `${inquiryCardLockedHeight.value}px` }
    : undefined
)
const inquirySubmittedSummary = reactive({
  reference: '',
  fullName: '',
  email: '',
  roomType: '',
  checkIn: '',
  checkOut: '',
})

function handleScroll() {
  isScrolled.value = window.scrollY > 24

  if (window.scrollY < 180) {
    activeNav.value = 'top'
    return
  }

  const nearBottom =
    window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 40
  if (nearBottom) {
    activeNav.value = 'contact'
    return
  }

  const sectionIds = ['contact', 'about', 'amenities', 'rooms']
  for (const id of sectionIds) {
    const el = document.getElementById(id)
    if (el && el.getBoundingClientRect().top <= 160) {
      activeNav.value = id
      return
    }
  }
  activeNav.value = 'top'
}

function handleResize() {
  if (window.innerWidth >= 960 && mobileMenuOpen.value) {
    mobileMenuOpen.value = false
  }
}

async function openRoomLightbox(room, event) {
  if (!room) return
  lastLightboxTrigger = event?.currentTarget || document.activeElement
  if (!lightboxRoom.value) {
    previousHtmlOverflow = document.documentElement.style.overflow
    previousBodyOverflow = document.body.style.overflow
    document.documentElement.style.overflow = 'hidden'
    document.body.style.overflow = 'hidden'
  }
  lightboxRoom.value = room
  await nextTick()
  lightboxCloseBtnRef.value?.focus()
}

function closeRoomLightbox() {
  if (!lightboxRoom.value) return
  lightboxRoom.value = null
  document.documentElement.style.overflow = previousHtmlOverflow
  document.body.style.overflow = previousBodyOverflow
  previousHtmlOverflow = ''
  previousBodyOverflow = ''
  if (lastLightboxTrigger && typeof lastLightboxTrigger.focus === 'function') {
    lastLightboxTrigger.focus()
  }
  lastLightboxTrigger = null
}

function handleKeydown(event) {
  if (lightboxRoom.value) {
    if (event.key === 'Escape') {
      event.preventDefault()
      closeRoomLightbox()
    } else if (event.key === 'Tab') {
      event.preventDefault()
      lightboxCloseBtnRef.value?.focus()
    }
    return
  }

  if (event.key === 'Escape' && mobileMenuOpen.value) {
    mobileMenuOpen.value = false
  }
}

function startHeroSlideshow() {
  stopHeroSlideshow()
  if (heroSlides.length <= 1) return
  if (typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) {
    return
  }
  slideTimerId = window.setInterval(() => {
    if (!isSlideHovered.value && !isAutoplayPausedByUser.value) {
      activeSlide.value = (activeSlide.value + 1) % heroSlides.length
    }
  }, 4500)
}

function stopHeroSlideshow() {
  if (slideTimerId !== null) {
    window.clearInterval(slideTimerId)
    slideTimerId = null
  }
}

function selectHeroSlide(index) {
  activeSlide.value = index
  isAutoplayPausedByUser.value = true
  stopHeroSlideshow()
}

function nextHeroSlide() {
  activeSlide.value = (activeSlide.value + 1) % heroSlides.length
  if (!isAutoplayPausedByUser.value) {
    startHeroSlideshow()
  }
}

function prevHeroSlide() {
  activeSlide.value = (activeSlide.value - 1 + heroSlides.length) % heroSlides.length
  if (!isAutoplayPausedByUser.value) {
    startHeroSlideshow()
  }
}

onMounted(async () => {
  handleScroll()
  window.addEventListener('scroll', handleScroll, { passive: true })
  window.addEventListener('resize', handleResize, { passive: true })
  window.addEventListener('keydown', handleKeydown)
  startHeroSlideshow()

  const initialHash = window.location.hash?.replace(/^#/, '')
  if (initialHash && ['rooms', 'amenities', 'about', 'contact', 'inquiry'].includes(initialHash)) {
    await nextTick()
    scrollToSection(initialHash)
  }
})

onBeforeUnmount(() => {
  window.removeEventListener('scroll', handleScroll)
  window.removeEventListener('resize', handleResize)
  window.removeEventListener('keydown', handleKeydown)
  stopHeroSlideshow()
  if (lightboxRoom.value) {
    document.documentElement.style.overflow = previousHtmlOverflow
    document.body.style.overflow = previousBodyOverflow
    lightboxRoom.value = null
  }
})

function scrollToSection(id) {
  if (id === 'top') {
    window.scrollTo({ top: 0, behavior: 'smooth' })
    replaySection('top')
    return
  }
  const el = document.getElementById(id)
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'start' })
    replaySection(id)
  }
}

function handleNavClick(target) {
  activeNav.value = target
  scrollToSection(target)
}

function handleMobileNav(target) {
  mobileMenuOpen.value = false
  handleNavClick(target)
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
  errors.message = ''
  inquirySubmitError.value = ''
}

function parseGuestCount(label) {
  const match = String(label || '').match(/^\s*(\d+)/)
  return match ? Number(match[1]) : null
}

async function handleSubmitInquiry() {
  if (isSubmittingInquiry.value) return
  clearErrors()
  let valid = true

  const trimmedName = inquiry.fullName.trim()
  const trimmedEmail = inquiry.email.trim()
  const currentTodayIso = getManilaIsoDate()
  const validRoomNames = rooms.map((room) => room.name)

  if (!trimmedName) {
    errors.fullName = 'Please enter your full name.'
    valid = false
  }

  const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
  if (!trimmedEmail) {
    errors.email = 'Please enter your email address.'
    valid = false
  } else if (!emailPattern.test(trimmedEmail)) {
    errors.email = 'Please enter a valid email address.'
    valid = false
  }

  if (!inquiry.roomType || !validRoomNames.includes(inquiry.roomType)) {
    errors.roomType = 'Please select a preferred room type.'
    valid = false
  }

  if (!inquiry.checkIn || !inquiry.checkOut) {
    errors.dates = 'Please select both check-in and check-out dates.'
    valid = false
  } else if (inquiry.checkIn < currentTodayIso) {
    errors.dates = 'Check-in date cannot be in the past.'
    valid = false
  } else if (inquiry.checkOut <= inquiry.checkIn) {
    errors.dates = 'Check-out date must be after check-in date.'
    valid = false
  }

  const parsedGuestsCount = parseGuestCount(inquiry.guests)
  if (!inquiry.guests || !guestOptions.includes(inquiry.guests) || !parsedGuestsCount) {
    errors.guests = 'Please select the number of guests.'
    valid = false
  }

  if (!valid) return

  isSubmittingInquiry.value = true
  try {
    const response = await submitPublicInquiry({
      full_name: trimmedName,
      email: trimmedEmail,
      preferred_room_type: inquiry.roomType,
      check_in_date: inquiry.checkIn,
      check_out_date: inquiry.checkOut,
      guests_count: parsedGuestsCount,
      guests_label: inquiry.guests,
      special_requests: inquiry.message.trim() || null,
      website: inquiry.website,
    })

    const saved = response?.data || {}
    if (inquiryCardRef.value) {
      inquiryCardLockedHeight.value = inquiryCardRef.value.offsetHeight
    }
    inquirySubmittedSummary.reference = saved.reference || ''
    inquirySubmittedSummary.fullName = saved.full_name || trimmedName
    inquirySubmittedSummary.email = saved.email || trimmedEmail
    inquirySubmittedSummary.roomType = saved.preferred_room_type || inquiry.roomType
    inquirySubmittedSummary.checkIn = saved.check_in_date || inquiry.checkIn
    inquirySubmittedSummary.checkOut = saved.check_out_date || inquiry.checkOut
    inquirySubmitted.value = true
  } catch (err) {
    const status = err?.response?.status
    const fieldErrors = err?.response?.data?.errors

    if (status === 422 && fieldErrors && typeof fieldErrors === 'object') {
      const firstOf = (key) => (Array.isArray(fieldErrors[key]) ? fieldErrors[key][0] : '')
      errors.fullName = firstOf('full_name')
      errors.email = firstOf('email')
      errors.roomType = firstOf('preferred_room_type')
      errors.dates = firstOf('check_in_date') || firstOf('check_out_date')
      errors.guests = firstOf('guests_count')
      errors.message = firstOf('special_requests')

      const hasMappedFieldError = Boolean(
        errors.fullName ||
          errors.email ||
          errors.roomType ||
          errors.dates ||
          errors.guests ||
          errors.message
      )
      if (!hasMappedFieldError) {
        inquirySubmitError.value =
          err?.response?.data?.message || 'Please review your inquiry details and try again.'
      }
    } else if (status === 429) {
      inquirySubmitError.value =
        'Too many inquiry attempts. Please wait a minute before trying again.'
    } else {
      inquirySubmitError.value =
        err?.response?.data?.message ||
        'We could not submit your inquiry right now. Please try again or contact our front desk directly.'
    }
  } finally {
    isSubmittingInquiry.value = false
  }
}

function resetInquiryForm() {
  inquiry.fullName = ''
  inquiry.email = ''
  inquiry.roomType = ''
  inquiry.checkIn = ''
  inquiry.checkOut = ''
  inquiry.guests = ''
  inquiry.message = ''
  inquiry.website = ''
  inquirySubmittedSummary.reference = ''
  clearErrors()
  inquirySubmitted.value = false
  inquiryCardLockedHeight.value = 0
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

.landing-btn:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.landing-btn--pill {
  border-radius: 9999px;
}

.landing-btn--nav {
  padding: 9px 18px;
  font-size: 0.8125rem;
  white-space: nowrap;
  flex-shrink: 0;
}

.landing-btn--hero {
  padding: 12px 28px;
  font-size: 0.875rem;
}

.landing-btn--gold {
  background-color: #e5b45c;
  color: #080d1a;
  border: 1px solid #e5b45c;
}

.landing-btn--gold:hover:not(:disabled) {
  background-color: #d9a64c;
  border-color: #d9a64c;
  transform: translateY(-1px);
}

.landing-btn--gold:active:not(:disabled) {
  transform: translateY(0);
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

.landing-btn--outline-hero {
  background-color: transparent;
  color: #ffffff;
  border: 1px solid rgba(255, 255, 255, 0.6);
}

.landing-btn--outline-hero:hover {
  border-color: #e5b45c;
  color: #e5b45c;
  background-color: rgba(229, 180, 92, 0.08);
}

.landing-btn--staff-pill {
  background-color: transparent;
  color: #ffffff;
  border: 1px solid rgba(255, 255, 255, 0.5);
  padding: 9px 18px;
  font-size: 0.8125rem;
  font-weight: 500;
  white-space: nowrap;
  flex-shrink: 0;
}

.landing-btn--staff-pill:hover {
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
  background: linear-gradient(
    to bottom,
    rgba(8, 13, 26, 0.72) 0%,
    rgba(8, 13, 26, 0.56) 100%
  );
  backdrop-filter: blur(8px);
  border-bottom: 1px solid rgba(255, 255, 255, 0.08);
  transition: background-color 0.22s ease, border-color 0.22s ease;
}

.landing-navbar.is-scrolled {
  background: rgba(8, 13, 26, 0.92);
  border-bottom-color: rgba(30, 46, 82, 0.85);
}

.landing-navbar__inner {
  width: 100%;
  max-width: 1440px;
  margin: 0 auto;
  padding: 0 24px;
  height: 86px;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  box-sizing: border-box;
}

.landing-brand {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  text-decoration: none;
  flex-shrink: 0;
}

.landing-brand--stacked {
  flex-direction: column;
  align-items: center;
  gap: 2px;
  text-align: center;
}

.landing-brand__crest {
  display: block;
  margin-bottom: 1px;
}

.landing-brand__wordmark {
  font-family: var(--font-display);
  font-size: 1.35rem;
  font-weight: 500;
  letter-spacing: 0.28em;
  line-height: 1.05;
  color: #e8cfa0;
  padding-left: 0.28em;
}

.landing-brand__tagline {
  font-family: var(--font-display);
  font-style: italic;
  font-size: 0.68rem;
  letter-spacing: 0.06em;
  color: #cbd5e1;
  opacity: 0.88;
  line-height: 1.1;
}

.landing-nav-links {
  display: none;
  align-items: center;
  gap: 32px;
}

.landing-nav-link {
  position: relative;
  color: #e2e8f0;
  text-decoration: none;
  font-size: 0.875rem;
  font-weight: 500;
  padding: 6px 0;
  transition: color 0.16s ease;
  white-space: nowrap;
}

.landing-nav-link:hover,
.landing-nav-link.is-active {
  color: #e5b45c;
}

.landing-nav-link::after {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  height: 1.5px;
  background-color: #e5b45c;
  border-radius: 9999px;
  transform: scaleX(0);
  transform-origin: left center;
  transition: transform 0.28s cubic-bezier(0.22, 1, 0.36, 1);
}

.landing-nav-link:hover::after,
.landing-nav-link.is-active::after {
  transform: scaleX(1);
}

.landing-nav-right {
  display: none;
  align-items: center;
  gap: 12px;
  flex-shrink: 0;
}

.landing-nav-link:focus-visible,
.landing-brand:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 3px;
  border-radius: 4px;
}

.landing-mobile-toggle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  border: 1px solid rgba(255, 255, 255, 0.2);
  border-radius: 8px;
  background: rgba(8, 13, 26, 0.55);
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

.landing-mobile-menu__link.is-active {
  color: #e5b45c;
}

.landing-mobile-menu__actions {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 8px;
}

/* 2. Full-Viewport Editorial Hero Section */
.landing-hero {
  position: relative;
  min-height: 100vh;
  padding-top: 86px;
  display: flex;
  align-items: center;
  overflow: hidden;
  background-color: #080d1a;
  box-sizing: border-box;
}

.landing-hero__slides {
  position: absolute;
  inset: 0;
  z-index: 0;
  overflow: hidden;
}

.landing-hero__bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  display: block;
  opacity: 0;
  transform: scale(1.03);
  transition: opacity 1000ms ease-in-out, transform 1000ms ease-in-out;
  will-change: opacity, transform;
}

.landing-hero__bg.is-active {
  opacity: 1;
  transform: scale(1);
}

.landing-hero__scrim {
  position: absolute;
  inset: 0;
  background: linear-gradient(
    to right,
    rgba(8, 13, 26, 0.85) 0%,
    rgba(8, 13, 26, 0.55) 40%,
    rgba(8, 13, 26, 0.15) 75%,
    rgba(8, 13, 26, 0.25) 100%
  );
}

.landing-hero__inner {
  position: relative;
  z-index: 2;
  width: 100%;
  max-width: 1440px;
  margin: 0 auto;
  padding: 40px 24px 108px;
  box-sizing: border-box;
}

.landing-hero__copy {
  max-width: 672px;
}

.landing-hero__headline {
  font-family: var(--font-display);
  font-size: clamp(3.15rem, 6.4vw, 5.4rem);
  font-weight: 500;
  line-height: 1.02;
  letter-spacing: -0.01em;
  color: #f8fafc;
  text-shadow: 0 2px 20px rgba(0, 0, 0, 0.65);
  margin: 0;
}

.hero-reveal--line {
  display: block;
}

.hero-reveal--word {
  display: inline-block;
}

.landing-hero__accent {
  font-style: italic;
  font-weight: 500;
  color: #e5b45c;
  display: inline-block;
  padding-right: 0.08em;
  text-shadow: 0 2px 20px rgba(0, 0, 0, 0.65);
}

.landing-hero__rule {
  display: block;
  width: 64px;
  height: 1.5px;
  background-color: #e5b45c;
  margin: 24px 0;
}

.landing-hero__subtext {
  font-size: 1.08rem;
  font-weight: 400;
  line-height: 1.6;
  color: #e2e8f0;
  text-shadow: 0 2px 14px rgba(0, 0, 0, 0.75);
  max-width: 520px;
  margin: 0;
}

.landing-hero__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  margin-top: 32px;
}

/* 3. Minimal Hero Controls & Bottom Indicators */
.hero-next-btn {
  position: absolute;
  right: 20px;
  bottom: 20px;
  z-index: 20;
  width: 38px;
  height: 38px;
  border-radius: 9999px;
  border: 1px solid rgba(255, 255, 255, 0.4);
  background-color: rgba(8, 13, 26, 0.42);
  backdrop-filter: blur(4px);
  color: #ffffff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;
}

.hero-next-btn:hover {
  border-color: #e5b45c;
  color: #e5b45c;
  background-color: rgba(8, 13, 26, 0.6);
}

.hero-next-btn:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 3px;
}

.hero-scroll-indicator {
  position: absolute;
  left: 20px;
  bottom: 18px;
  z-index: 3;
  display: inline-flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  background: transparent;
  border: none;
  padding: 4px;
  cursor: pointer;
}

.hero-scroll-indicator:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 4px;
  border-radius: 9999px;
}

.hero-scroll-indicator__line {
  width: 1px;
  height: 20px;
  background: linear-gradient(to bottom, rgba(255, 255, 255, 0.15), rgba(255, 255, 255, 0.75));
}

.hero-scroll-indicator__mouse {
  width: 20px;
  height: 32px;
  border: 1.5px solid rgba(255, 255, 255, 0.72);
  border-radius: 9999px;
  display: inline-flex;
  justify-content: center;
  padding-top: 6px;
  box-sizing: border-box;
  transition: border-color 0.18s ease;
}

.hero-scroll-indicator:hover .hero-scroll-indicator__mouse {
  border-color: #e5b45c;
}

.hero-scroll-indicator__wheel {
  width: 2.5px;
  height: 7px;
  border-radius: 9999px;
  background-color: #ffffff;
}

.hero-slide-indicators {
  position: absolute;
  right: 68px;
  bottom: 29px;
  z-index: 3;
  display: flex;
  align-items: center;
  gap: 6px;
}

.hero-slide-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: none;
  padding: 8px 2px;
  cursor: pointer;
}

.hero-slide-btn:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
  border-radius: 4px;
}

.hero-slide-bar {
  display: block;
  width: 22px;
  height: 2.5px;
  border-radius: 9999px;
  background-color: rgba(255, 255, 255, 0.4);
  transition: width 0.3s ease, background-color 0.3s ease;
}

.hero-slide-btn:hover .hero-slide-bar {
  background-color: rgba(255, 255, 255, 0.7);
}

.hero-slide-btn.is-active .hero-slide-bar {
  width: 32px;
  background-color: #e5b45c;
}

/* Section Helpers */
.landing-section {
  padding: 76px 0;
}

#rooms,
#amenities,
#about,
#contact,
#inquiry {
  scroll-margin-top: 86px;
}

.section-header {
  margin-bottom: 32px;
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

.section-heading {
  font-family: var(--font-display);
  font-size: clamp(2rem, 3.2vw, 2.75rem);
  font-weight: 500;
  line-height: 1.15;
  color: #f8fafc;
  margin: 0;
}

/* 3. Editorial Rooms & Suites Showcase */
.landing-section--rooms {
  background: linear-gradient(180deg, #080d1a 0%, #0b1224 18%, #0b1224 100%);
  border-top: 1px solid rgba(229, 180, 92, 0.14);
  padding: 92px 0 104px;
}

.rooms-editorial-header {
  display: flex;
  flex-direction: column;
  gap: 18px;
  padding-bottom: 44px;
  margin-bottom: 56px;
  border-bottom: 1px solid rgba(229, 180, 92, 0.18);
}

.rooms-editorial-header__title {
  font-size: clamp(2.35rem, 4.2vw, 3.35rem);
  color: #f7f3eb;
  letter-spacing: -0.01em;
}

.rooms-editorial-header__italic {
  font-style: italic;
  font-weight: 500;
  color: #e5b45c;
}

.rooms-editorial-header__lead {
  font-size: 0.96rem;
  line-height: 1.7;
  color: #d8cab4;
  opacity: 0.86;
  max-width: 440px;
  margin: 0;
}

.rooms-editorial-stack {
  display: flex;
  flex-direction: column;
  gap: 72px;
}

.room-feature {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 28px;
  align-items: center;
}

.room-feature--executive .room-feature__media {
  order: -1;
}

.room-feature__media {
  position: relative;
  overflow: hidden;
  border-radius: 14px;
  background-color: #080d1a;
  border: 1px solid rgba(229, 180, 92, 0.2);
  box-shadow: 0 24px 54px rgba(0, 0, 0, 0.36);
  cursor: pointer;
  transition: border-color 0.35s ease, box-shadow 0.35s ease;
}

.room-feature__media:hover {
  border-color: rgba(229, 180, 92, 0.45);
  box-shadow: 0 28px 60px rgba(0, 0, 0, 0.46);
}

.room-feature__media:focus-visible {
  outline: 2px solid #efbf04;
  outline-offset: 4px;
}

.room-feature__expand-hint {
  position: absolute;
  right: 14px;
  bottom: 14px;
  z-index: 2;
  width: 34px;
  height: 34px;
  border-radius: 9999px;
  background-color: rgba(8, 13, 26, 0.65);
  border: 1px solid rgba(239, 191, 4, 0.45);
  color: #efbf04;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  opacity: 0;
  transition: opacity 0.24s ease, background-color 0.2s ease;
  pointer-events: none;
}

.room-feature__media:hover .room-feature__expand-hint,
.room-feature__media:focus-visible .room-feature__expand-hint {
  opacity: 1;
}

.room-feature__media--wide {
  aspect-ratio: 16 / 10;
}

.room-feature__media--portrait {
  aspect-ratio: 4 / 5;
  max-height: 620px;
  width: 100%;
}

.room-feature__media--panoramic {
  aspect-ratio: 16 / 9;
}

.room-feature__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  display: block;
  will-change: transform;
}

.room-feature__content {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  min-width: 0;
}

.room-feature__meta-row {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 14px;
}

.room-feature__index {
  font-family: var(--font-display);
  font-size: 1.05rem;
  font-style: italic;
  color: #e5b45c;
  letter-spacing: 0.06em;
}

.room-feature__divider {
  width: 28px;
  height: 1px;
  background-color: rgba(229, 180, 92, 0.45);
}

.room-feature__kicker {
  font-family: var(--font-sans);
  font-size: 0.7rem;
  font-weight: 600;
  letter-spacing: 0.2em;
  text-transform: uppercase;
  color: #d8cab4;
}

.room-feature__title {
  font-family: var(--font-display);
  font-size: clamp(2rem, 3.2vw, 2.75rem);
  font-weight: 500;
  line-height: 1.1;
  color: #f7f3eb;
  margin: 0 0 16px;
}

.room-feature__title--large {
  font-size: clamp(2.15rem, 3.6vw, 3.05rem);
  margin-bottom: 0;
}

.room-feature__desc {
  font-size: 0.95rem;
  line-height: 1.75;
  color: #cbd5e1;
  max-width: 480px;
  margin: 0;
}

.room-feature__action {
  margin-top: 26px;
}

.room-editorial-cta {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  padding: 11px 24px;
  border-radius: 9999px;
  background-color: transparent;
  border: 1px solid rgba(229, 180, 92, 0.55);
  color: #f7f3eb;
  font-family: var(--font-sans);
  font-size: 0.84rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  cursor: pointer;
  transition: background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease, gap 0.18s ease;
}

.room-editorial-cta:hover {
  background-color: #e5b45c;
  border-color: #e5b45c;
  color: #080d1a;
  gap: 14px;
  transform: translateY(-1px);
}

.room-editorial-cta:active {
  transform: translateY(0);
}

.room-editorial-cta:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 3px;
}

.room-feature--presidential {
  display: flex;
  flex-direction: column;
  gap: 32px;
}

.room-feature__caption-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 20px;
  align-items: start;
}

.room-feature__caption-right .room-feature__desc {
  max-width: 560px;
}

/* 4. Editorial Amenities / Experiences (Warm Ivory Canvas) */
.landing-section--experiences {
  background-color: #f7f3eb;
  color: #142247;
  padding: 92px 0 100px;
}

.experiences-header {
  display: flex;
  flex-direction: column;
  gap: 18px;
  padding-bottom: 40px;
  margin-bottom: 52px;
  border-bottom: 1px solid rgba(20, 34, 71, 0.14);
}

.experiences-eyebrow {
  display: inline-block;
  font-family: var(--font-sans);
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.22em;
  text-transform: uppercase;
  color: #9e7a16;
  margin-bottom: 8px;
}

.experiences-heading {
  font-family: var(--font-display);
  font-size: clamp(2.35rem, 4.2vw, 3.35rem);
  font-weight: 500;
  line-height: 1.1;
  letter-spacing: -0.01em;
  color: #142247;
  margin: 0;
}

.experiences-header__lead {
  font-size: 0.96rem;
  line-height: 1.72;
  color: #46536b;
  max-width: 440px;
  margin: 0;
}

.experience-hero-feature {
  display: flex;
  flex-direction: column;
  gap: 28px;
  margin-bottom: 64px;
}

.experience-media {
  overflow: hidden;
  background-color: #e9e2d4;
}

.experience-media--hero {
  aspect-ratio: 16 / 9;
}

.experience-media--dining {
  aspect-ratio: 16 / 10;
}

.experience-media--spa {
  aspect-ratio: 16 / 10;
}

.experience-media__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
  will-change: transform;
}

.experience-media__img--pool {
  object-position: center 52%;
}

.experience-media__img--dining {
  object-position: center 55%;
}

.experience-media__img--spa {
  object-position: center 48%;
}

.experience-hero-feature__caption {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  align-items: end;
}

.experience-meta-row {
  display: inline-flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 10px;
}

.experience-meta-row__index {
  font-family: var(--font-display);
  font-size: 1.05rem;
  font-style: italic;
  font-weight: 600;
  color: #b48a14;
  letter-spacing: 0.05em;
}

.experience-meta-row__line {
  width: 28px;
  height: 1.5px;
  background-color: #efbf04;
}

.experience-meta-row__kicker {
  font-family: var(--font-sans);
  font-size: 0.6875rem;
  font-weight: 600;
  letter-spacing: 0.2em;
  text-transform: uppercase;
  color: #5b677d;
}

.experience-feature-title {
  font-family: var(--font-display);
  font-size: clamp(1.85rem, 2.8vw, 2.45rem);
  font-weight: 500;
  line-height: 1.12;
  color: #142247;
  margin: 0 0 10px;
}

.experience-feature-title--large {
  font-size: clamp(2.1rem, 3.4vw, 2.85rem);
  margin-bottom: 0;
}

.experience-feature-desc {
  font-size: 0.95rem;
  line-height: 1.72;
  color: #46536b;
  max-width: 520px;
  margin: 0;
}

.experience-pair {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 52px;
  margin-bottom: 68px;
}

.experience-secondary {
  display: flex;
  flex-direction: column;
  gap: 22px;
  min-width: 0;
}

.experience-secondary__body {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
}

.experience-essentials {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 32px;
  padding-top: 48px;
  border-top: 1px solid rgba(20, 34, 71, 0.16);
}

.experience-essential {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.experience-essential__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding-bottom: 12px;
  margin-bottom: 16px;
  border-bottom: 1px solid rgba(20, 34, 71, 0.12);
}

.experience-essential__index {
  font-family: var(--font-display);
  font-size: 1rem;
  font-style: italic;
  font-weight: 600;
  color: #b48a14;
}

.experience-essential__icon {
  color: #142247;
  opacity: 0.78;
}

.experience-essential__title {
  font-family: var(--font-display);
  font-size: 1.55rem;
  font-weight: 600;
  line-height: 1.2;
  color: #142247;
  margin: 0 0 8px;
}

.experience-essential__desc {
  font-size: 0.88rem;
  line-height: 1.68;
  color: #4a5770;
  margin: 0;
}

/* 4b. About Section (Inline 2-Slide Horizontal Carousel) */
.landing-section--about {
  position: relative;
  background-color: #142247;
  color: #f7f3eb;
  padding: 96px 0 80px;
}

.about-prev-btn {
  position: absolute;
  left: 20px;
  bottom: 24px;
  z-index: 20;
  width: 38px;
  height: 38px;
  border-radius: 9999px;
  border: 1px solid rgba(255, 255, 255, 0.4);
  background-color: rgba(8, 13, 26, 0.35);
  backdrop-filter: blur(4px);
  color: #ffffff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;
}

.about-prev-btn:hover {
  border-color: #e5b45c;
  color: #e5b45c;
  background-color: rgba(8, 13, 26, 0.6);
}

.about-prev-btn:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 3px;
}

.about-prev-fade-enter-active,
.about-prev-fade-leave-active {
  transition: opacity 0.25s ease;
}

.about-prev-fade-enter-from,
.about-prev-fade-leave-to {
  opacity: 0;
}

.about-carousel {
  width: 100%;
  overflow: hidden;
}

.about-carousel__track {
  display: flex;
  width: 200%;
  transition: transform 700ms cubic-bezier(0.22, 1, 0.36, 1);
  will-change: transform;
}

.about-slide {
  width: 50%;
  flex: 0 0 50%;
  box-sizing: border-box;
  display: flex;
  align-items: center;
}

.about-grid {
  width: 100%;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 36px;
  align-items: center;
}

.about-media {
  overflow: hidden;
  border: 1px solid rgba(239, 191, 4, 0.22);
  background-color: #0d1630;
  aspect-ratio: 16 / 9;
}

.about-media--detail {
  border-radius: 12px;
  border-color: #1e2e52;
}

.about-media__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center 48%;
  display: block;
  will-change: transform;
}

.about-media__img--detail {
  object-position: 78% 45%;
}

.about-col {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  min-width: 0;
}

.about-eyebrow {
  display: inline-block;
  font-family: var(--font-sans);
  font-size: 0.72rem;
  font-weight: 600;
  letter-spacing: 0.22em;
  text-transform: uppercase;
  color: #e5b45c;
  margin-bottom: 12px;
}

.about-col__heading {
  font-family: var(--font-display);
  font-size: clamp(2.15rem, 3.6vw, 3.1rem);
  font-weight: 500;
  line-height: 1.12;
  letter-spacing: -0.01em;
  color: #f7f3eb;
  margin: 0;
}

.about-col__heading--story {
  font-size: clamp(1.95rem, 3vw, 2.55rem);
  margin-bottom: 22px;
}

.about-col__rule {
  display: block;
  width: 56px;
  height: 1.5px;
  background-color: #efbf04;
  margin: 22px 0;
}

.about-col__text {
  font-size: 0.98rem;
  line-height: 1.78;
  color: #e2dfd7;
  max-width: 480px;
  margin: 0 0 28px;
}

.about-story-cta,
.about-back-cta {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  padding: 11px 24px;
  border-radius: 9999px;
  background-color: transparent;
  border: 1px solid rgba(229, 180, 92, 0.6);
  color: #f7f3eb;
  font-family: var(--font-sans);
  font-size: 0.84rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  cursor: pointer;
  transition: background-color 0.18s ease, border-color 0.18s ease, color 0.18s ease, gap 0.18s ease, transform 0.18s ease;
}

.about-back-cta {
  border-color: rgba(247, 243, 235, 0.38);
  padding: 11px 22px;
}

.about-story-cta:hover {
  background-color: #e5b45c;
  border-color: #e5b45c;
  color: #080d1a;
  gap: 14px;
  transform: translateY(-1px);
}

.about-story-cta:active {
  transform: translateY(0);
}

.about-back-cta:hover {
  border-color: #e5b45c;
  color: #e5b45c;
  background-color: rgba(229, 180, 92, 0.08);
}

.about-story-cta:focus-visible,
.about-back-cta:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 3px;
}

.about-story-pillars {
  list-style: none;
  padding: 0;
  margin: 0 0 24px;
  width: 100%;
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.about-story-pillar {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  padding: 13px 16px;
  border-radius: 10px;
  background-color: rgba(11, 18, 36, 0.58);
  border: 1px solid #1e2e52;
}

.about-story-pillar__icon {
  color: #e5b45c;
  flex-shrink: 0;
  margin-top: 2px;
}

.about-story-pillar__title {
  font-family: var(--font-sans);
  font-size: 0.88rem;
  font-weight: 600;
  color: #f7f3eb;
  margin: 0 0 3px;
}

.about-story-pillar__text {
  font-size: 0.83rem;
  line-height: 1.55;
  color: #cbd5e1;
  margin: 0;
}

.about-story-actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

.about-carousel__indicators {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  margin-top: 40px;
}

.about-indicator-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: none;
  padding: 8px 4px;
  cursor: pointer;
}

.about-indicator-btn:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
  border-radius: 4px;
}

.about-indicator-bar {
  display: block;
  width: 28px;
  height: 2.5px;
  border-radius: 9999px;
  background-color: rgba(148, 163, 184, 0.4);
  transition: width 0.3s ease, background-color 0.3s ease;
}

.about-indicator-btn:hover .about-indicator-bar {
  background-color: rgba(248, 250, 252, 0.72);
}

.about-indicator-btn.is-active .about-indicator-bar {
  width: 42px;
  background-color: #e5b45c;
}

/* 5. Contact & Reservation Inquiry (Full-Bleed Navy / Room Photo Split) */
.landing-section--contact-split {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.contact-half {
  display: flex;
  align-items: center;
  box-sizing: border-box;
  min-width: 0;
}

.contact-half--navy {
  background-color: #080d1a;
  color: #f8fafc;
  padding: 64px 24px;
}

.contact-half--photo {
  position: relative;
  overflow: hidden;
  background-color: #080d1a;
  padding: 56px 24px 72px;
  justify-content: center;
}

.contact-half__bg {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: center;
  z-index: 0;
}

.contact-half__scrim {
  position: absolute;
  inset: 0;
  background-color: rgba(8, 13, 26, 0.3);
  z-index: 1;
}

.contact-info-col {
  width: 100%;
  max-width: 440px;
  margin: 0 auto;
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

.contact-list__link {
  text-decoration: none;
  transition: color 0.16s ease;
}

.contact-list__link:hover {
  color: #e5b45c;
}

.contact-list__link:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
  border-radius: 3px;
}

.contact-list__text--sub {
  color: #cbd5e1;
}

.inquiry-card {
  position: relative;
  z-index: 2;
  display: flex;
  flex-direction: column;
  width: 100%;
  max-width: 640px;
  background-color: #0d1630;
  border: 1px solid #1e2e52;
  border-radius: 16px;
  padding: 32px 24px;
  color: #f8fafc;
  box-shadow: 0 25px 50px -12px rgba(8, 13, 26, 0.55);
  box-sizing: border-box;
}

.inquiry-card__title {
  font-family: var(--font-display);
  font-size: 1.7rem;
  font-weight: 500;
  color: #f8fafc;
  margin: 0 0 18px;
}

.inquiry-form__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 12px 16px;
  margin-bottom: 18px;
}

.inquiry-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-width: 0;
}

.inquiry-field--full {
  grid-column: 1 / -1;
}

.inquiry-date-field {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.inquiry-sublabel {
  font-size: 0.7rem;
  font-weight: 500;
  color: #94a3b8;
  letter-spacing: 0.03em;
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
  padding: 9px 12px;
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
  grid-template-columns: minmax(0, 1fr);
  gap: 10px;
}

.inquiry-input--date {
  color-scheme: dark;
  padding-left: 10px;
  padding-right: 10px;
}

.inquiry-textarea {
  resize: vertical;
  min-height: 62px;
}

.inquiry-error {
  font-size: 0.72rem;
  color: #fca5a5;
}

.inquiry-honeypot {
  position: absolute;
  left: -9999px;
  width: 1px;
  height: 1px;
  overflow: hidden;
  opacity: 0;
  pointer-events: none;
}

.inquiry-submit-error {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 10px 12px;
  margin-bottom: 14px;
  border-radius: 8px;
  border: 1px solid rgba(248, 113, 113, 0.45);
  background-color: rgba(248, 113, 113, 0.1);
  color: #fecaca;
  font-size: 0.8rem;
  line-height: 1.45;
}

.inquiry-success__value--ref {
  color: #e5b45c;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.04em;
}

.inquiry-submit {
  width: 100%;
  padding: 11px 24px;
}

.inquiry-success {
  flex: 1;
  min-height: 420px;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  text-align: center;
  padding: 12px 4px;
}

.inquiry-success__badge {
  width: 56px;
  height: 56px;
  border-radius: 9999px;
  background-color: rgba(229, 180, 92, 0.15);
  border: 1px solid rgba(229, 180, 92, 0.4);
  color: #e5b45c;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-bottom: 20px;
}

.inquiry-success__title {
  font-family: var(--font-display);
  font-size: 2rem;
  font-weight: 500;
  line-height: 1.15;
  color: #f8fafc;
  margin: 0;
}

.inquiry-success__text {
  font-size: 0.875rem;
  line-height: 1.65;
  color: #cbd5e1;
  max-width: 420px;
  margin: 8px 0 0;
}

.inquiry-success__summary {
  width: 100%;
  max-width: 440px;
  border-top: 1px solid #1e2e52;
  border-bottom: 1px solid #1e2e52;
  padding: 16px 0;
  margin: 24px 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.inquiry-success__row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 16px;
  text-align: left;
}

.inquiry-success__label {
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #94a3b8;
  flex-shrink: 0;
}

.inquiry-success__value {
  font-size: 0.875rem;
  font-weight: 500;
  color: #f8fafc;
  margin: 0;
  text-align: right;
  word-break: break-word;
}

.inquiry-success__btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  border-radius: 9999px;
  border: 1px solid rgba(229, 180, 92, 0.6);
  background-color: transparent;
  color: #e5b45c;
  padding: 10px 24px;
  font-family: var(--font-sans);
  font-size: 0.875rem;
  font-weight: 500;
  cursor: pointer;
  transition: background-color 0.18s ease, color 0.18s ease, border-color 0.18s ease;
}

.inquiry-success__btn:hover {
  background-color: #e5b45c;
  border-color: #e5b45c;
  color: #080d1a;
}

.inquiry-success__btn:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 3px;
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

.landing-footer__link--button {
  background: transparent;
  border: none;
  padding: 0;
  font-family: var(--font-sans);
  text-align: left;
  cursor: pointer;
}

.landing-footer__link:hover {
  color: #e5b45c;
}

.landing-footer__link:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
  border-radius: 3px;
}

.landing-footer__social-col {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.landing-footer__socials {
  list-style: none;
  padding: 0;
  margin: 0;
  display: flex;
  align-items: center;
  gap: 12px;
}

.landing-social-link {
  color: #94a3b8;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: default;
  transition: color 0.16s ease;
}

.landing-social-link:hover {
  color: #e5b45c;
}

.visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip: rect(0, 0, 0, 0);
  white-space: nowrap;
  border: 0;
}

/* Luxury Guest Information Dialogs */
.lux-dialog {
  display: flex;
  flex-direction: column;
  max-height: 85vh;
  background-color: #0b1224;
  border: 1px solid #1e2e52;
  border-radius: 16px;
  overflow: hidden;
  color: #f8fafc;
  font-family: var(--font-sans);
  box-shadow: 0 28px 64px rgba(0, 0, 0, 0.55);
}

.lux-dialog__header {
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 18px 18px 0;
  border-bottom: 1px solid rgba(30, 46, 82, 0.8);
  flex-shrink: 0;
}

.lux-dialog__header-top {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.lux-dialog__title {
  font-family: var(--font-display);
  font-size: clamp(1.5rem, 4.5vw, 1.85rem);
  font-weight: 500;
  line-height: 1.15;
  color: #f8fafc;
  margin: 0;
}

.lux-dialog__close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 34px;
  height: 34px;
  border-radius: 8px;
  border: 1px solid #1e2e52;
  background-color: rgba(16, 27, 56, 0.7);
  color: #cbd5e1;
  cursor: pointer;
  flex-shrink: 0;
  transition: color 0.16s ease, border-color 0.16s ease;
}

.lux-dialog__close:hover {
  color: #e5b45c;
  border-color: rgba(229, 180, 92, 0.6);
}

.lux-dialog__close:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
}

.lux-dialog__tabs {
  display: flex;
  align-items: center;
  flex-wrap: nowrap;
  gap: 14px;
  margin-bottom: -1px;
  overflow-x: auto;
  scrollbar-width: none;
}

.lux-dialog__tabs::-webkit-scrollbar {
  display: none;
}

.lux-dialog__tab {
  position: relative;
  background: transparent;
  border: none;
  border-bottom: 2px solid transparent;
  padding: 8px 0 10px;
  color: #94a3b8;
  font-family: var(--font-sans);
  font-size: 0.76rem;
  font-weight: 500;
  letter-spacing: 0.01em;
  white-space: nowrap;
  cursor: pointer;
  transition: color 0.16s ease, border-color 0.16s ease;
}

.lux-dialog__tab:hover {
  color: #f8fafc;
}

.lux-dialog__tab.is-active {
  color: #e5b45c;
  border-bottom-color: #e5b45c;
}

.lux-dialog__tab:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: -2px;
  border-radius: 3px;
}

.lux-dialog__body {
  padding: 16px 18px 18px;
  overflow-y: auto;
  flex: 1 1 auto;
  min-height: 0;
  scrollbar-width: thin;
  scrollbar-color: rgba(229, 180, 92, 0.3) transparent;
}

.lux-dialog__body::-webkit-scrollbar {
  width: 5px;
}

.lux-dialog__body::-webkit-scrollbar-track {
  background: transparent;
}

.lux-dialog__body::-webkit-scrollbar-thumb {
  background-color: rgba(229, 180, 92, 0.3);
  border-radius: 9999px;
}

.lux-dialog__body::-webkit-scrollbar-thumb:hover {
  background-color: rgba(229, 180, 92, 0.52);
}

.lux-dialog__lead {
  font-size: 0.9rem;
  line-height: 1.6;
  color: #94a3b8;
  margin: 0 0 14px;
}

/* Editorial FAQ Accordion */
.faq-accordion {
  display: flex;
  flex-direction: column;
}

.faq-accordion__item {
  border-bottom: 1px solid rgba(30, 46, 82, 0.8);
}

.faq-accordion__item:last-child {
  border-bottom: none;
}

.faq-accordion__trigger {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 14px 0;
  background: transparent;
  border: none;
  text-align: left;
  cursor: pointer;
  transition: opacity 0.16s ease;
}

.faq-accordion__trigger:focus-visible {
  outline: 2px solid #e5b45c;
  outline-offset: 2px;
  border-radius: 4px;
}

.faq-accordion__question {
  font-family: var(--font-sans);
  font-size: 0.88rem;
  font-weight: 600;
  color: #e5b45c;
  line-height: 1.45;
}

.faq-accordion__chevron {
  color: #94a3b8;
  flex-shrink: 0;
  transition: transform 0.2s ease, color 0.16s ease;
}

.faq-accordion__item.is-open .faq-accordion__chevron {
  transform: rotate(180deg);
  color: #e5b45c;
}

.faq-accordion__panel {
  padding: 0 0 15px;
}

.faq-accordion__answer {
  font-size: 0.86rem;
  line-height: 1.65;
  color: #cbd5e1;
  margin: 0;
}

/* Editorial Policies & Terms List */
.info-list {
  margin: 0;
  display: flex;
  flex-direction: column;
}

.info-list__item {
  padding: 14px 0;
  border-bottom: 1px solid rgba(30, 46, 82, 0.8);
}

.info-list__item:first-child {
  padding-top: 8px;
}

.info-list__item:last-child {
  border-bottom: none;
  padding-bottom: 4px;
}

.info-list__heading {
  font-size: 0.86rem;
  font-weight: 600;
  color: #e5b45c;
  margin: 0 0 6px;
}

.info-list__text {
  font-size: 0.86rem;
  line-height: 1.65;
  color: #cbd5e1;
  margin: 0;
}

.lux-dialog__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 10px;
  padding: 12px 18px 16px;
  border-top: 1px solid rgba(30, 46, 82, 0.8);
  flex-shrink: 0;
}

.lux-dialog__btn {
  padding: 9px 22px;
  font-size: 0.84rem;
}

.landing-footer__copy {
  font-size: 0.75rem;
  color: #64748b;
  margin: 0;
}

/* Responsive Breakpoints */
@media (min-width: 480px) {
  .inquiry-dates-row {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .lux-dialog__header {
    gap: 14px;
    padding: 20px 26px 0;
  }

  .lux-dialog__tabs {
    gap: 24px;
  }

  .lux-dialog__tab {
    padding: 8px 0 11px;
    font-size: 0.82rem;
    letter-spacing: 0.02em;
  }

  .lux-dialog__body {
    padding: 18px 26px 20px;
  }

  .lux-dialog__actions {
    gap: 12px;
    padding: 14px 26px 18px;
  }
}

@media (min-width: 640px) {
  .landing-hero__inner {
    padding: 56px 88px 112px 48px;
  }

  .hero-next-btn {
    right: 24px;
    bottom: auto;
    top: 50%;
    transform: translateY(-50%);
    width: 44px;
    height: 44px;
    background-color: rgba(8, 13, 26, 0.35);
  }

  .hero-scroll-indicator {
    left: 50%;
    bottom: 24px;
    transform: translateX(-50%);
    gap: 10px;
    padding: 6px;
  }

  .hero-scroll-indicator__line {
    height: 24px;
  }

  .hero-scroll-indicator__mouse {
    width: 22px;
    height: 36px;
    padding-top: 7px;
  }

  .hero-slide-indicators {
    right: 32px;
    bottom: 28px;
    gap: 8px;
  }

  .hero-slide-bar {
    width: 28px;
  }

  .hero-slide-btn.is-active .hero-slide-bar {
    width: 40px;
  }

  .rooms-editorial-header {
    flex-direction: row;
    align-items: flex-end;
    justify-content: space-between;
    gap: 32px;
  }

  .room-feature--deluxe {
    grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
    gap: 40px;
  }

  .room-feature--executive {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr);
    gap: 40px;
  }

  .room-feature--executive .room-feature__media {
    order: 0;
  }

  .room-feature__caption-grid {
    grid-template-columns: minmax(0, 0.85fr) minmax(0, 1.15fr);
    gap: 36px;
  }

  .experiences-header {
    flex-direction: row;
    align-items: flex-end;
    justify-content: space-between;
    gap: 32px;
  }

  .experience-hero-feature__caption {
    grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
    gap: 36px;
  }

  .experience-pair {
    grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr);
    gap: 36px;
    align-items: start;
  }

  .experience-media--spa {
    aspect-ratio: 4 / 3;
  }

  .experience-essentials {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 32px;
  }

  .inquiry-form__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .inquiry-card {
    padding: 32px;
  }

  .landing-footer__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (min-width: 960px) {
  .landing-navbar__inner {
    padding: 0 24px;
    gap: 16px;
  }

  .landing-nav-links,
  .landing-nav-right {
    display: flex;
  }

  .landing-mobile-toggle,
  .landing-mobile-menu {
    display: none;
  }

  .landing-hero__inner {
    padding: 56px 80px 104px;
  }

  .hero-slide-indicators {
    right: 48px;
  }

  .landing-section--rooms {
    padding: 112px 0 124px;
  }

  .rooms-editorial-stack {
    gap: 104px;
  }

  .room-feature--deluxe {
    grid-template-columns: minmax(0, 1.55fr) minmax(0, 1fr);
    gap: 64px;
  }

  .room-feature--executive {
    grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.05fr);
    gap: 72px;
  }

  .room-feature--executive .room-feature__content {
    padding-left: 36px;
  }

  .room-feature__media--panoramic {
    aspect-ratio: 21 / 10;
  }

  .room-feature__caption-grid {
    grid-template-columns: minmax(0, 0.85fr) minmax(0, 1.15fr);
    gap: 64px;
    padding: 4px 12px 0;
  }

  .landing-section--experiences {
    padding: 112px 0 120px;
  }

  .experience-hero-feature {
    margin-bottom: 88px;
  }

  .experience-hero-feature__caption {
    grid-template-columns: minmax(0, 0.85fr) minmax(0, 1.15fr);
    gap: 64px;
  }

  .experience-pair {
    grid-template-columns: minmax(0, 1.32fr) minmax(0, 0.95fr);
    gap: 56px;
    margin-bottom: 84px;
  }

  .experience-secondary--spa {
    margin-top: 56px;
  }

  .experience-essentials {
    gap: 48px;
    padding-top: 56px;
  }

  .landing-section--about {
    padding: 112px 0 88px;
  }

  .about-prev-btn {
    left: 24px;
    bottom: auto;
    top: 50%;
    transform: translateY(-50%);
    width: 44px;
    height: 44px;
  }

  .landing-section--about .landing-container {
    padding-left: 84px;
    padding-right: 84px;
  }

  .about-grid {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 56px;
  }

  .about-grid--story {
    grid-template-columns: minmax(0, 1.12fr) minmax(0, 0.88fr);
    gap: 56px;
  }

  .about-media {
    aspect-ratio: 16 / 10;
  }

  .about-media--detail {
    aspect-ratio: 4 / 3;
  }

  .landing-section--contact-split {
    grid-template-columns: minmax(0, 38%) minmax(0, 62%);
  }

  .contact-half--navy {
    padding: 56px 48px 56px 40px;
    justify-content: flex-end;
  }

  .contact-half--photo {
    padding: 56px 48px;
    justify-content: center;
  }

  .contact-info-col {
    margin: 0;
  }

  .inquiry-card {
    padding: 28px 32px;
  }

  .landing-footer__grid {
    grid-template-columns: minmax(0, 1.3fr) minmax(0, 0.9fr) minmax(0, 1.15fr) minmax(0, 0.9fr) minmax(0, 1.35fr);
    gap: 0;
    align-items: start;
  }

  .landing-footer__brand {
    padding-right: 18px;
  }

  .landing-footer__col {
    padding: 0 18px;
    border-left: 1px solid #1e2e52;
    min-height: 108px;
  }

  .landing-footer__social-col {
    padding-left: 18px;
    border-left: 1px solid #1e2e52;
    align-items: flex-end;
    text-align: right;
    min-height: 108px;
    justify-content: center;
  }
}

@media (min-width: 1180px) {
  .landing-navbar__inner {
    padding: 0 36px;
    gap: 24px;
  }

  .landing-nav-links {
    gap: 56px;
  }

  .landing-nav-right {
    gap: 12px;
  }

  .landing-btn--staff-pill {
    padding: 10px 20px;
    font-size: 0.875rem;
  }

  .landing-btn--nav {
    padding: 10px 24px;
    font-size: 0.875rem;
  }

  .hero-next-btn {
    right: 32px;
  }

  .about-prev-btn {
    left: 32px;
  }
}

@media (min-width: 1360px) {
  .landing-section--about .landing-container {
    padding-left: 24px;
    padding-right: 24px;
  }
}

@media (min-width: 1180px) {

  .contact-half--navy {
    padding: 60px 64px 60px 48px;
  }

  .contact-half--photo {
    padding: 60px 64px;
  }

  .inquiry-card {
    padding: 30px 36px;
  }

  .landing-footer__brand {
    padding-right: 28px;
  }

  .landing-footer__col {
    padding: 0 28px;
  }

  .landing-footer__social-col {
    padding-left: 28px;
  }
}

/* Subtle Hero Scroll Indicator Micro-Animation & Reduced Motion Overrides */
@keyframes heroMouseBounce {
  0%,
  100% {
    transform: translateY(0);
    opacity: 0.9;
  }
  50% {
    transform: translateY(6px);
    opacity: 0.45;
  }
}

@media (prefers-reduced-motion: no-preference) {
  .hero-scroll-indicator__wheel {
    animation: heroMouseBounce 2.2s ease-in-out infinite;
  }
}

@media (prefers-reduced-motion: reduce) {
  .landing-hero__bg {
    transition: none;
    transform: none;
  }

  .about-carousel__track {
    transition: none;
  }

  .hero-slide-bar,
  .about-indicator-bar,
  .landing-nav-link::after,
  .room-feature__media,
  .room-feature__expand-hint {
    transition: none;
  }

  .landing-btn--gold:hover:not(:disabled),
  .room-editorial-cta:hover,
  .about-story-cta:hover {
    transform: none;
  }
}
</style>

<style>
/* Room Photography Lightbox Overlay (teleported to body) */
.room-lightbox {
  position: fixed;
  inset: 0;
  z-index: 2400;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 56px 24px 36px;
  background-color: rgba(6, 10, 20, 0.92);
  backdrop-filter: blur(8px);
  box-sizing: border-box;
}

.room-lightbox__close {
  position: fixed;
  top: 20px;
  right: 20px;
  z-index: 2;
  width: 44px;
  height: 44px;
  border-radius: 9999px;
  border: 1px solid rgba(255, 255, 255, 0.24);
  background-color: rgba(13, 22, 48, 0.72);
  color: #f8fafc;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: border-color 0.2s ease, color 0.2s ease, background-color 0.2s ease;
}

.room-lightbox__close:hover {
  border-color: #efbf04;
  color: #efbf04;
  background-color: rgba(13, 22, 48, 0.92);
}

.room-lightbox__close:focus-visible {
  outline: 2px solid #efbf04;
  outline-offset: 3px;
}

.room-lightbox__figure {
  margin: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  max-width: min(92vw, 1360px);
  max-height: 86vh;
}

.room-lightbox__img {
  display: block;
  width: auto;
  height: auto;
  max-width: min(92vw, 1360px);
  max-height: 76vh;
  object-fit: contain;
  box-shadow: 0 32px 72px rgba(0, 0, 0, 0.65);
}

.room-lightbox__caption {
  margin-top: 18px;
  display: inline-flex;
  align-items: center;
  gap: 12px;
}

.room-lightbox__caption-rule {
  width: 28px;
  height: 1.5px;
  background-color: #efbf04;
  flex-shrink: 0;
}

.room-lightbox__caption-name {
  font-family: var(--font-display, 'Cormorant Garamond', Georgia, serif);
  font-size: clamp(1.2rem, 2.2vw, 1.55rem);
  font-weight: 500;
  letter-spacing: 0.02em;
  color: #f7f3eb;
  line-height: 1.2;
}

/* Smooth fade-and-scale entrance / exit */
.room-lightbox-enter-active,
.room-lightbox-leave-active {
  transition: opacity 0.28s ease;
}

.room-lightbox-enter-active .room-lightbox__figure,
.room-lightbox-leave-active .room-lightbox__figure {
  transition: opacity 0.3s cubic-bezier(0.22, 1, 0.36, 1),
    transform 0.32s cubic-bezier(0.22, 1, 0.36, 1);
}

.room-lightbox-enter-from,
.room-lightbox-leave-to {
  opacity: 0;
}

.room-lightbox-enter-from .room-lightbox__figure,
.room-lightbox-leave-to .room-lightbox__figure {
  opacity: 0;
  transform: scale(0.95);
}

@media (min-width: 640px) {
  .room-lightbox {
    padding: 64px 48px 44px;
  }

  .room-lightbox__close {
    top: 28px;
    right: 32px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .room-lightbox-enter-active,
  .room-lightbox-leave-active,
  .room-lightbox-enter-active .room-lightbox__figure,
  .room-lightbox-leave-active .room-lightbox__figure,
  .room-lightbox__close {
    transition: none;
  }

  .room-lightbox-enter-from .room-lightbox__figure,
  .room-lightbox-leave-to .room-lightbox__figure {
    transform: none;
  }
}
</style>
