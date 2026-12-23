import { onMounted, onBeforeUnmount, nextTick, watch } from 'vue'
import gsap from 'gsap'
import { ScrollTrigger } from 'gsap/ScrollTrigger'

gsap.registerPlugin(ScrollTrigger)

const LUXURY_EASE = 'power3.out'
const SOFT_EASE = 'power2.out'
const BI_DIRECTIONAL = 'play reverse play reverse'

/**
 * Scoped GSAP bi-directional scroll animation & parallax system for the Resotel landing page.
 *
 * Behavior:
 * - Scrolling DOWN: text, media frames, cards, and footer smoothly reveal into view.
 * - Continuing DOWN past a section: elements smoothly reverse out as they leave the top.
 * - Scrolling UP: previous sections smoothly play back into view and reverse when leaving bottom.
 * - Scrubbed continuous parallax on Hero, Rooms, Amenities, About, and Contact photography.
 * - Zero carousel conflicts: preserves .landing-hero__bg CSS slideshow and .about-carousel__track.
 * - Accessibility-first: gated by gsap.matchMedia('(prefers-reduced-motion: no-preference)') with
 *   full unmount cleanup and fail-safe visibility if JS/GSAP fails.
 */
export function useLandingAnimations(rootRef, { aboutSlideIndex } = {}) {
  let mm = null
  let refreshRafId = null
  let aboutSlideTween = null
  let isDisposed = false

  function prefersReducedMotion() {
    return (
      typeof window !== 'undefined' &&
      Boolean(window.matchMedia?.('(prefers-reduced-motion: reduce)').matches)
    )
  }

  function handleWindowLoadRefresh() {
    if (!isDisposed) {
      ScrollTrigger.refresh()
    }
  }

  /**
   * Bi-directional editorial media frame reveal (opacity + subtle clip-path + rise)
   * paired with independent scrubbed continuous parallax on the inner <img>.
   */
  function animateMediaAndParallax(
    container,
    imgSelector,
    {
      rounded = false,
      start = 'top 86%',
      end = 'bottom 10%',
      parallaxDistance = 6,
      scaleFrom = 1.12,
      scaleTo = 1.04,
    } = {}
  ) {
    if (!container) return

    const initialClip = rounded
      ? 'inset(8% 0% 0% 0% round 14px)'
      : 'inset(8% 0% 0% 0%)'
    const finalClip = rounded
      ? 'inset(0% 0% 0% 0% round 14px)'
      : 'inset(0% 0% 0% 0%)'

    gsap.fromTo(
      container,
      {
        opacity: 0,
        y: 26,
        clipPath: initialClip,
      },
      {
        opacity: 1,
        y: 0,
        clipPath: finalClip,
        duration: 0.9,
        ease: LUXURY_EASE,
        scrollTrigger: {
          trigger: container,
          start,
          end,
          toggleActions: BI_DIRECTIONAL,
        },
      }
    )

    const img = imgSelector ? container.querySelector(imgSelector) : null
    if (img) {
      gsap.fromTo(
        img,
        {
          yPercent: -parallaxDistance,
          scale: scaleFrom,
        },
        {
          yPercent: parallaxDistance,
          scale: scaleTo,
          ease: 'none',
          scrollTrigger: {
            trigger: container,
            start: 'top bottom',
            end: 'bottom top',
            scrub: 0.6,
          },
        }
      )
    }
  }

  /**
   * Bi-directional staggered text sequence reveal (plays on enter & enterBack,
   * reverses cleanly on leave & leaveBack).
   */
  function animateTextSequence(targets, triggerEl, options = {}) {
    const elements = gsap.utils.toArray(targets).filter(Boolean)
    if (!elements.length) return

    const {
      y = 30,
      duration = 0.82,
      stagger = 0.11,
      start = 'top 84%',
      end = 'bottom 12%',
      delay = 0,
    } = options

    gsap.fromTo(
      elements,
      {
        opacity: 0,
        y,
      },
      {
        opacity: 1,
        y: 0,
        duration,
        stagger,
        delay,
        ease: LUXURY_EASE,
        scrollTrigger: {
          trigger: triggerEl || elements[0],
          start,
          end,
          toggleActions: BI_DIRECTIONAL,
        },
      }
    )
  }

  /**
   * One-shot editorial text reveal whenever the user switches between
   * About Resotel Slide 1 and Slide 2 without interfering with the CSS carousel track.
   */
  function animateAboutSlide(slideIndex) {
    const root = rootRef.value
    if (!root || isDisposed || prefersReducedMotion()) return

    const slideSelector = slideIndex === 1 ? '.about-slide:nth-child(2)' : '.about-slide:first-child'
    const activeSlideEl = root.querySelector(slideSelector)
    if (!activeSlideEl) return

    const targetSelector =
      slideIndex === 1
        ? '.about-eyebrow, .about-col__heading--story, .about-story-pillar, .about-story-actions'
        : '.about-eyebrow, .about-col__heading, .about-col__text, .about-story-cta'

    const targets = gsap.utils.toArray(activeSlideEl.querySelectorAll(targetSelector)).filter(Boolean)
    if (!targets.length) return

    if (aboutSlideTween) {
      aboutSlideTween.kill()
      aboutSlideTween = null
    }

    aboutSlideTween = gsap.fromTo(
      targets,
      {
        opacity: 0,
        y: 28,
      },
      {
        opacity: 1,
        y: 0,
        duration: 0.82,
        stagger: 0.11,
        delay: 0.18,
        ease: LUXURY_EASE,
        onComplete: () => {
          aboutSlideTween = null
        },
      }
    )
  }

  function initAnimations() {
    const root = rootRef.value
    if (!root || isDisposed) return

    cleanup()

    try {
      mm = gsap.matchMedia()

      mm.add('(prefers-reduced-motion: no-preference)', () => {
        const q = gsap.utils.selector(root)

        // ------------------------------------------------------------------
        // 1. Hero Entrance + Scrubbed Scroll-Out & Background Parallax
        //    (animates .landing-hero__slides wrapper & .landing-hero__copy parent
        //    so CSS carousel on .landing-hero__bg stays 100% conflict-free)
        // ------------------------------------------------------------------
        const heroSection = root.querySelector('.landing-hero')
        const heroTl = gsap.timeline({
          delay: 0.12,
          defaults: { ease: LUXURY_EASE },
        })

        const heroScrim = q('.landing-hero__scrim')
        if (heroScrim.length) {
          heroTl.from(
            heroScrim,
            {
              opacity: 0.35,
              duration: 0.95,
              ease: SOFT_EASE,
              clearProps: 'opacity',
            },
            0
          )
        }

        const heroLines = q('.hero-reveal--line')
        if (heroLines.length) {
          heroTl.from(
            heroLines,
            {
              opacity: 0,
              y: 35,
              duration: 0.9,
              stagger: 0.15,
              clearProps: 'transform,opacity',
            },
            0.1
          )
        }

        const heroRule = q('.hero-reveal--rule')
        if (heroRule.length) {
          heroTl.from(
            heroRule,
            {
              scaleX: 0,
              transformOrigin: 'left center',
              duration: 0.72,
              ease: SOFT_EASE,
              clearProps: 'transform,transformOrigin',
            },
            0.42
          )
        }

        const heroSubtext = q('.hero-reveal--subtext')
        if (heroSubtext.length) {
          heroTl.from(
            heroSubtext,
            {
              opacity: 0,
              y: 28,
              duration: 0.85,
              clearProps: 'transform,opacity',
            },
            0.52
          )
        }

        const heroButtons = q('.hero-reveal--actions > *')
        if (heroButtons.length) {
          heroTl.from(
            heroButtons,
            {
              opacity: 0,
              y: 24,
              duration: 0.78,
              stagger: 0.13,
              clearProps: 'transform,opacity',
            },
            0.66
          )
        }

        const heroControls = q('.hero-next-btn, .hero-scroll-indicator, .hero-slide-indicators')
        if (heroControls.length) {
          heroTl.from(
            heroControls,
            {
              opacity: 0,
              y: 12,
              duration: 0.65,
              ease: SOFT_EASE,
              clearProps: 'transform,opacity',
            },
            0.84
          )
        }

        if (heroSection) {
          const heroSlidesWrap = heroSection.querySelector('.landing-hero__slides')
          if (heroSlidesWrap) {
            gsap.fromTo(
              heroSlidesWrap,
              { yPercent: 0, scale: 1 },
              {
                yPercent: 14,
                scale: 1.07,
                ease: 'none',
                scrollTrigger: {
                  trigger: heroSection,
                  start: 'top top',
                  end: 'bottom top',
                  scrub: 0.6,
                },
              }
            )
          }

          const heroCopy = heroSection.querySelector('.landing-hero__copy')
          if (heroCopy) {
            gsap.fromTo(
              heroCopy,
              { y: 0, opacity: 1 },
              {
                y: -52,
                opacity: 0.15,
                ease: 'none',
                scrollTrigger: {
                  trigger: heroSection,
                  start: 'top top',
                  end: 'bottom top',
                  scrub: 0.6,
                },
              }
            )
          }
        }

        // ------------------------------------------------------------------
        // 2. Rooms & Suites (Bi-Directional Text + Media Reveal + Parallax)
        // ------------------------------------------------------------------
        const roomsHeader = root.querySelector('.rooms-editorial-header')
        if (roomsHeader) {
          animateTextSequence(
            roomsHeader.querySelectorAll(
              '.section-eyebrow, .rooms-editorial-header__title, .rooms-editorial-header__lead'
            ),
            roomsHeader,
            { y: 30, duration: 0.85, stagger: 0.13, start: 'top 84%', end: 'bottom 12%' }
          )
        }

        const roomArticles = root.querySelectorAll('.room-feature')
        roomArticles.forEach((article) => {
          const media = article.querySelector('.room-feature__media')
          animateMediaAndParallax(media, '.room-feature__img', {
            rounded: true,
            start: 'top 86%',
            end: 'bottom 10%',
          })

          const textContainer =
            article.querySelector('.room-feature__content') ||
            article.querySelector('.room-feature__caption-grid') ||
            article
          const textTargets = article.querySelectorAll(
            '.room-feature__meta-row, .room-feature__title, .room-feature__desc, .room-feature__action'
          )
          animateTextSequence(textTargets, textContainer, {
            y: 30,
            duration: 0.82,
            stagger: 0.12,
            start: 'top 84%',
            end: 'bottom 12%',
          })
        })

        // ------------------------------------------------------------------
        // 3. Amenities & Experiences (Bi-Directional Text + Media + Parallax)
        // ------------------------------------------------------------------
        const expHeader = root.querySelector('.experiences-header')
        if (expHeader) {
          animateTextSequence(
            expHeader.querySelectorAll(
              '.experiences-eyebrow, .experiences-heading, .experiences-header__lead'
            ),
            expHeader,
            { y: 30, duration: 0.85, stagger: 0.13, start: 'top 84%', end: 'bottom 12%' }
          )
        }

        const poolFeature = root.querySelector('.experience-hero-feature')
        if (poolFeature) {
          const poolMedia = poolFeature.querySelector('.experience-media--hero')
          animateMediaAndParallax(poolMedia, '.experience-media__img', {
            start: 'top 86%',
            end: 'bottom 10%',
          })

          const poolCaption = poolFeature.querySelector('.experience-hero-feature__caption')
          if (poolCaption) {
            animateTextSequence(
              poolCaption.querySelectorAll(
                '.experience-meta-row, .experience-feature-title, .experience-feature-desc'
              ),
              poolCaption,
              { y: 30, duration: 0.82, stagger: 0.12, start: 'top 86%', end: 'bottom 12%' }
            )
          }
        }

        const secondaryAmenities = root.querySelectorAll('.experience-secondary')
        secondaryAmenities.forEach((card) => {
          const media = card.querySelector('.experience-media')
          animateMediaAndParallax(media, '.experience-media__img', {
            start: 'top 86%',
            end: 'bottom 10%',
          })

          const body = card.querySelector('.experience-secondary__body')
          if (body) {
            animateTextSequence(
              body.querySelectorAll(
                '.experience-meta-row, .experience-feature-title, .experience-feature-desc'
              ),
              body,
              { y: 28, duration: 0.8, stagger: 0.11, start: 'top 86%', end: 'bottom 12%' }
            )
          }
        })

        const essentialsWrap = root.querySelector('.experience-essentials')
        if (essentialsWrap) {
          const essentialItems = essentialsWrap.querySelectorAll('.experience-essential')
          essentialItems.forEach((item, index) => {
            const textTargets = item.querySelectorAll(
              '.experience-essential__index, .experience-essential__title, .experience-essential__desc'
            )
            animateTextSequence(textTargets, essentialsWrap, {
              y: 28,
              duration: 0.8,
              stagger: 0.1,
              delay: index * 0.11,
              start: 'top 86%',
              end: 'bottom 12%',
            })
          })
        }

        // ------------------------------------------------------------------
        // 4. About Resotel (Bi-Directional Slide 1 + Parallax; Carousel Intact)
        // ------------------------------------------------------------------
        const aboutSection = root.querySelector('#about')
        const aboutSlide1 = root.querySelector('.about-slide:first-child')
        if (aboutSection && aboutSlide1) {
          const aboutMedia = aboutSlide1.querySelector('.about-media')
          animateMediaAndParallax(aboutMedia, '.about-media__img', {
            start: 'top 84%',
            end: 'bottom 10%',
          })

          const aboutCol = aboutSlide1.querySelector('.about-col') || aboutSection
          const aboutRule = aboutSlide1.querySelector('.about-col__rule')
          if (aboutRule) {
            gsap.fromTo(
              aboutRule,
              { scaleX: 0, transformOrigin: 'left center' },
              {
                scaleX: 1,
                duration: 0.72,
                delay: 0.2,
                ease: SOFT_EASE,
                scrollTrigger: {
                  trigger: aboutCol,
                  start: 'top 84%',
                  end: 'bottom 12%',
                  toggleActions: BI_DIRECTIONAL,
                },
              }
            )
          }

          const aboutCopy = aboutSlide1.querySelectorAll(
            '.about-eyebrow, .about-col__heading, .about-col__text, .about-story-cta'
          )
          animateTextSequence(aboutCopy, aboutCol, {
            y: 30,
            duration: 0.84,
            stagger: 0.12,
            start: 'top 84%',
            end: 'bottom 12%',
          })

          const aboutIndicators = aboutSection.querySelector('.about-carousel__indicators')
          if (aboutIndicators) {
            gsap.fromTo(
              aboutIndicators,
              { opacity: 0, y: 14 },
              {
                opacity: 1,
                y: 0,
                duration: 0.65,
                delay: 0.25,
                ease: SOFT_EASE,
                scrollTrigger: {
                  trigger: aboutSection,
                  start: 'top 84%',
                  end: 'bottom 10%',
                  toggleActions: BI_DIRECTIONAL,
                },
              }
            )
          }
        }

        // ------------------------------------------------------------------
        // 5. Contact & Reservation Inquiry (Bi-Directional + Backdrop Parallax)
        //    (Card animates as one unified element; form fields stay immediate)
        // ------------------------------------------------------------------
        const contactSection = root.querySelector('#contact')
        if (contactSection) {
          const contactInfoCol = contactSection.querySelector('.contact-info-col') || contactSection
          const contactTextItems = contactInfoCol.querySelectorAll(
            '.section-eyebrow, .section-heading, .contact-list__item'
          )
          animateTextSequence(contactTextItems, contactInfoCol, {
            y: 30,
            duration: 0.82,
            stagger: 0.11,
            start: 'top 84%',
            end: 'bottom 8%',
          })

          const contactPhotoHalf = contactSection.querySelector('.contact-half--photo')
          const contactBg = contactSection.querySelector('.contact-half__bg')
          if (contactPhotoHalf && contactBg) {
            gsap.fromTo(
              contactBg,
              { yPercent: -5, scale: 1.1 },
              {
                yPercent: 5,
                scale: 1.04,
                ease: 'none',
                scrollTrigger: {
                  trigger: contactPhotoHalf,
                  start: 'top bottom',
                  end: 'bottom top',
                  scrub: 0.6,
                },
              }
            )
          }

          const inquiryCard = contactSection.querySelector('.inquiry-card')
          if (inquiryCard) {
            gsap.fromTo(
              inquiryCard,
              {
                opacity: 0,
                y: 45,
                scale: 0.96,
              },
              {
                opacity: 1,
                y: 0,
                scale: 1,
                duration: 0.9,
                ease: LUXURY_EASE,
                scrollTrigger: {
                  trigger: inquiryCard,
                  start: 'top 84%',
                  end: 'bottom 8%',
                  toggleActions: BI_DIRECTIONAL,
                },
              }
            )
          }
        }

        // ------------------------------------------------------------------
        // 6. Footer Bi-Directional Stagger
        // ------------------------------------------------------------------
        const footer = root.querySelector('.landing-footer')
        if (footer) {
          const footerTargets = footer.querySelectorAll(
            '.landing-footer__brand .landing-brand__wordmark, .landing-footer__tagline, .landing-footer__heading, .landing-footer__list li, .landing-footer__copy'
          )
          animateTextSequence(footerTargets, footer, {
            y: 24,
            duration: 0.78,
            stagger: 0.05,
            start: 'top 95%',
            end: 'bottom top',
          })
        }
      }, root)

      // Recalculate trigger offsets after fonts/initial paint settle
      refreshRafId = window.requestAnimationFrame(() => {
        if (!isDisposed) {
          ScrollTrigger.refresh()
        }
      })

      if (document.fonts?.ready) {
        document.fonts.ready.then(() => {
          if (!isDisposed) {
            ScrollTrigger.refresh()
          }
        })
      }
    } catch {
      // Fail-safe: revert any partial inline styles so all page content stays visible
      cleanup()
    }
  }

  function cleanup() {
    if (refreshRafId !== null) {
      window.cancelAnimationFrame(refreshRafId)
      refreshRafId = null
    }
    if (aboutSlideTween) {
      aboutSlideTween.kill()
      aboutSlideTween = null
    }
    if (mm) {
      mm.revert()
      mm = null
    }
  }

  if (aboutSlideIndex) {
    watch(aboutSlideIndex, (nextIndex, prevIndex) => {
      if (nextIndex !== prevIndex) {
        animateAboutSlide(nextIndex)
      }
    })
  }

  onMounted(async () => {
    isDisposed = false
    window.addEventListener('load', handleWindowLoadRefresh)
    await nextTick()
    initAnimations()
  })

  onBeforeUnmount(() => {
    isDisposed = true
    window.removeEventListener('load', handleWindowLoadRefresh)
    cleanup()
  })
}
