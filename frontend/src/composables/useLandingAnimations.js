import { onMounted, onBeforeUnmount, nextTick, watch } from 'vue'
import gsap from 'gsap'
import { ScrollTrigger } from 'gsap/ScrollTrigger'

gsap.registerPlugin(ScrollTrigger)

const LUXURY_EASE = 'power3.out'
const SOFT_EASE = 'power2.out'

/**
 * Entrance-only GSAP text animation + subtle image parallax system for the Resotel landing page.
 *
 * Behavior:
 * - Zero exit animation: text NEVER fades out or hides while visible or when scrolling away.
 * - Entrance replays smoothly whenever a section enters from off-screen (scrolling down OR back up)
 *   AND whenever the visitor clicks Home, Rooms & Suites, Experiences, About, or Contact in the navbar.
 * - Top navbar (<header>) and Reservation Inquiry form (.inquiry-card) remain 100% static.
 * - Subtle scrubbed image parallax is preserved on Hero, Rooms, Amenities, About, and Contact photos.
 * - Zero carousel conflicts: preserves .landing-hero__bg CSS slideshow and .about-carousel__track.
 */
export function useLandingAnimations(rootRef, { aboutSlideIndex } = {}) {
  let mm = null
  let observer = null
  let refreshRafId = null
  let aboutSlideTween = null
  let navReplayTimer = null
  let isDisposed = false
  let playHeroEntranceFn = null
  const revealStates = new WeakMap()
  const sectionReplayers = new Map()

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
   * Register a re-arming entrance-only reveal:
   * - Plays smoothly when entering from off-screen (never plays an exit animation).
   * - Re-arms silently ONLY after the trigger has completely left the viewport,
   *   so text stays 100% visible and readable at all times while on screen.
   */
  function registerEntranceReveal(triggerEl, playFn, { sectionKey = null, playOnMountIfVisible = true } = {}) {
    if (!triggerEl || !observer) return

    const state = {
      armed: true,
      lastPlayedAt: 0,
      play: () => {
        const now = performance.now()
        if (now - state.lastPlayedAt < 350) return
        state.lastPlayedAt = now
        state.armed = false
        playFn()
      },
    }

    revealStates.set(triggerEl, state)

    if (sectionKey) {
      const list = sectionReplayers.get(sectionKey) || []
      list.push(state)
      sectionReplayers.set(sectionKey, list)
    }

    // If initially off-screen, keep hidden before first entrance so scroll-in is crisp
    const rect = triggerEl.getBoundingClientRect()
    const isCurrentlyVisible = rect.top < window.innerHeight && rect.bottom > 0
    if (!isCurrentlyVisible) {
      state.armed = true
    } else if (!playOnMountIfVisible) {
      state.armed = false
    }

    observer.observe(triggerEl)
  }

  /**
   * Entrance-only staggered text sequence reveal (no exit animation).
   */
  function animateTextSequence(targets, triggerEl, options = {}) {
    const elements = gsap.utils.toArray(targets).filter(Boolean)
    if (!elements.length) return

    const {
      y = 34,
      duration = 0.85,
      stagger = 0.11,
      delay = 0,
      sectionKey = null,
    } = options

    const trigger = triggerEl || elements[0]

    registerEntranceReveal(
      trigger,
      () => {
        gsap.fromTo(
          elements,
          { opacity: 0, y },
          {
            opacity: 1,
            y: 0,
            duration,
            stagger,
            delay,
            ease: LUXURY_EASE,
            overwrite: 'auto',
            clearProps: 'transform,opacity',
          }
        )
      },
      { sectionKey }
    )
  }

  /**
   * Subtle continuous scrubbed parallax on editorial photography (without hiding/exiting images).
   */
  function animateMediaAndParallax(
    container,
    imgSelector,
    {
      rounded = false,
      parallaxDistance = 6,
      scaleFrom = 1.12,
      scaleTo = 1.04,
    } = {}
  ) {
    if (!container) return

    const initialClip = rounded
      ? 'inset(6% 0% 0% 0% round 14px)'
      : 'inset(6% 0% 0% 0%)'
    const finalClip = rounded
      ? 'inset(0% 0% 0% 0% round 14px)'
      : 'inset(0% 0% 0% 0%)'

    // Reveal photo frame once on initial scroll down; never fade out photos
    const rect = container.getBoundingClientRect()
    if (rect.top >= window.innerHeight) {
      gsap.set(container, { opacity: 0, y: 24, clipPath: initialClip })
      ScrollTrigger.create({
        trigger: container,
        start: 'top 86%',
        once: true,
        onEnter: () => {
          gsap.to(container, {
            opacity: 1,
            y: 0,
            clipPath: finalClip,
            duration: 0.9,
            ease: LUXURY_EASE,
            clearProps: 'transform,opacity,clipPath',
          })
        },
      })
    }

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
   * Editorial text reveal when switching between About Resotel Slide 1 and Slide 2.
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
        y: 30,
      },
      {
        opacity: 1,
        y: 0,
        duration: 0.85,
        stagger: 0.11,
        delay: 0.12,
        ease: LUXURY_EASE,
        overwrite: 'auto',
        clearProps: 'transform,opacity',
        onComplete: () => {
          aboutSlideTween = null
        },
      }
    )
  }

  /**
   * Replay the entrance animation for a specific section when navigated via navbar or CTA buttons.
   */
  function replaySection(targetId) {
    if (isDisposed || prefersReducedMotion()) return

    const normalized = targetId === 'inquiry' ? 'contact' : targetId

    if (navReplayTimer) {
      window.clearTimeout(navReplayTimer)
      navReplayTimer = null
    }

    const triggerReplay = () => {
      if (isDisposed) return

      if (normalized === 'top') {
        playHeroEntranceFn?.()
        return
      }

      if (normalized === 'about' && aboutSlideIndex?.value === 1) {
        animateAboutSlide(1)
        return
      }

      const states = sectionReplayers.get(normalized)
      if (states?.length) {
        states.forEach((state) => {
          state.lastPlayedAt = 0
          state.play()
        })
      }
    }

    // Small delay lets smooth scrolling bring the section into view before the entrance plays
    navReplayTimer = window.setTimeout(() => {
      navReplayTimer = null
      triggerReplay()
    }, 220)
  }

  function initAnimations() {
    const root = rootRef.value
    if (!root || isDisposed) return

    cleanup()

    try {
      mm = gsap.matchMedia()

      mm.add('(prefers-reduced-motion: no-preference)', () => {
        const q = gsap.utils.selector(root)

        observer = new IntersectionObserver(
          (entries) => {
            entries.forEach((entry) => {
              const state = revealStates.get(entry.target)
              if (!state) return

              if (entry.isIntersecting) {
                if (state.armed) {
                  state.play()
                }
              } else {
                // Re-arm silently only after completely off-screen (ZERO exit animation)
                state.armed = true
              }
            })
          },
          {
            threshold: 0.12,
          }
        )

        // ------------------------------------------------------------------
        // 1. Hero Entrance (Plays on load, when scrolling back to Home, or clicking Home)
        //    + Subtle Scrubbed Background Parallax
        // ------------------------------------------------------------------
        const heroSection = root.querySelector('.landing-hero')
        const heroCopy = heroSection?.querySelector('.landing-hero__copy')

        const playHeroEntrance = () => {
          const heroTl = gsap.timeline({
            defaults: { ease: LUXURY_EASE },
          })

          const heroWords = q('.hero-reveal--word')
          if (heroWords.length) {
            heroTl.fromTo(
              heroWords,
              { opacity: 0, y: 26, filter: 'blur(10px)' },
              {
                opacity: 1,
                y: 0,
                filter: 'blur(0px)',
                duration: 1.05,
                stagger: 0.28,
                ease: LUXURY_EASE,
                overwrite: 'auto',
                clearProps: 'transform,opacity,filter',
              },
              0.08
            )
          }

          const heroRule = q('.hero-reveal--rule')
          if (heroRule.length) {
            heroTl.fromTo(
              heroRule,
              { scaleX: 0, transformOrigin: 'left center' },
              {
                scaleX: 1,
                duration: 0.72,
                ease: SOFT_EASE,
                overwrite: 'auto',
                clearProps: 'transform,transformOrigin',
              },
              0.82
            )
          }

          const heroSubtext = q('.hero-reveal--subtext')
          if (heroSubtext.length) {
            heroTl.fromTo(
              heroSubtext,
              { opacity: 0, y: 22, filter: 'blur(6px)' },
              {
                opacity: 1,
                y: 0,
                filter: 'blur(0px)',
                duration: 0.9,
                overwrite: 'auto',
                clearProps: 'transform,opacity,filter',
              },
              0.94
            )
          }

          const heroButtons = q('.hero-reveal--actions > *')
          if (heroButtons.length) {
            heroTl.fromTo(
              heroButtons,
              { opacity: 0, y: 20 },
              {
                opacity: 1,
                y: 0,
                duration: 0.8,
                stagger: 0.13,
                overwrite: 'auto',
                clearProps: 'transform,opacity',
              },
              1.1
            )
          }
        }

        playHeroEntranceFn = playHeroEntrance

        if (heroCopy) {
          registerEntranceReveal(heroCopy, playHeroEntrance, {
            sectionKey: 'top',
            playOnMountIfVisible: false,
          })

          // Always play the Soft Blur Fade-Up immediately when the landing page opens at the Hero
          const heroRect = heroCopy.getBoundingClientRect()
          if (heroRect.top < window.innerHeight && heroRect.bottom > 0) {
            const heroWords = q('.hero-reveal--word')
            const heroRule = q('.hero-reveal--rule')
            const heroSubtext = q('.hero-reveal--subtext')
            const heroButtons = q('.hero-reveal--actions > *')

            if (heroWords.length) gsap.set(heroWords, { opacity: 0, y: 26, filter: 'blur(10px)' })
            if (heroRule.length) gsap.set(heroRule, { scaleX: 0, transformOrigin: 'left center' })
            if (heroSubtext.length) gsap.set(heroSubtext, { opacity: 0, y: 22, filter: 'blur(6px)' })
            if (heroButtons.length) gsap.set(heroButtons, { opacity: 0, y: 20 })

            window.requestAnimationFrame(() => {
              if (!isDisposed) {
                playHeroEntrance()
              }
            })
          }
        }

        const heroControls = q('.hero-next-btn, .hero-scroll-indicator, .hero-slide-indicators')
        if (heroControls.length) {
          gsap.fromTo(
            heroControls,
            { opacity: 0, y: 12 },
            {
              opacity: 1,
              y: 0,
              duration: 0.65,
              delay: 0.75,
              ease: SOFT_EASE,
              clearProps: 'transform,opacity',
            }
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
        }

        // ------------------------------------------------------------------
        // 2. Rooms & Suites (Header + All 3 Rooms + Subtle Photo Parallax)
        // ------------------------------------------------------------------
        const roomsHeader = root.querySelector('.rooms-editorial-header')
        if (roomsHeader) {
          animateTextSequence(
            roomsHeader.querySelectorAll(
              '.section-eyebrow, .rooms-editorial-header__title, .rooms-editorial-header__lead'
            ),
            roomsHeader,
            { y: 34, duration: 0.88, stagger: 0.12, sectionKey: 'rooms' }
          )
        }

        const roomArticles = root.querySelectorAll('.room-feature')
        roomArticles.forEach((article, idx) => {
          const media = article.querySelector('.room-feature__media')
          animateMediaAndParallax(media, '.room-feature__img', { rounded: true })

          const textContainer =
            article.querySelector('.room-feature__content') ||
            article.querySelector('.room-feature__caption-grid') ||
            article
          const textTargets = article.querySelectorAll(
            '.room-feature__meta-row, .room-feature__title, .room-feature__desc, .room-feature__action'
          )
          animateTextSequence(textTargets, textContainer, {
            y: 34,
            duration: 0.86,
            stagger: 0.11,
            sectionKey: idx === 0 ? 'rooms' : null,
          })
        })

        // ------------------------------------------------------------------
        // 3. Amenities & Experiences (Header + Pool + Dining/Spa + 04–06 + Parallax)
        // ------------------------------------------------------------------
        const expHeader = root.querySelector('.experiences-header')
        if (expHeader) {
          animateTextSequence(
            expHeader.querySelectorAll(
              '.experiences-eyebrow, .experiences-heading, .experiences-header__lead'
            ),
            expHeader,
            { y: 34, duration: 0.88, stagger: 0.12, sectionKey: 'amenities' }
          )
        }

        const poolFeature = root.querySelector('.experience-hero-feature')
        if (poolFeature) {
          const poolMedia = poolFeature.querySelector('.experience-media--hero')
          animateMediaAndParallax(poolMedia, '.experience-media__img')

          const poolCaption = poolFeature.querySelector('.experience-hero-feature__caption')
          if (poolCaption) {
            animateTextSequence(
              poolCaption.querySelectorAll(
                '.experience-meta-row, .experience-feature-title, .experience-feature-desc'
              ),
              poolCaption,
              { y: 32, duration: 0.85, stagger: 0.11 }
            )
          }
        }

        const secondaryAmenities = root.querySelectorAll('.experience-secondary')
        secondaryAmenities.forEach((card) => {
          const media = card.querySelector('.experience-media')
          animateMediaAndParallax(media, '.experience-media__img')

          const body = card.querySelector('.experience-secondary__body')
          if (body) {
            animateTextSequence(
              body.querySelectorAll(
                '.experience-meta-row, .experience-feature-title, .experience-feature-desc'
              ),
              body,
              { y: 32, duration: 0.84, stagger: 0.11 }
            )
          }
        })

        const essentialsWrap = root.querySelector('.experience-essentials')
        if (essentialsWrap) {
          const essentialTargets = essentialsWrap.querySelectorAll(
            '.experience-essential__top, .experience-essential__title, .experience-essential__desc'
          )
          animateTextSequence(essentialTargets, essentialsWrap, {
            y: 28,
            duration: 0.8,
            stagger: 0.08,
          })
        }

        // ------------------------------------------------------------------
        // 4. About Resotel (Slide 1 Full Text + Rule + Indicators + Parallax)
        // ------------------------------------------------------------------
        const aboutSection = root.querySelector('#about')
        const aboutSlide1 = root.querySelector('.about-slide:first-child')
        if (aboutSection && aboutSlide1) {
          const aboutMedia = aboutSlide1.querySelector('.about-media')
          animateMediaAndParallax(aboutMedia, '.about-media__img')

          const aboutCol = aboutSlide1.querySelector('.about-col') || aboutSection
          const aboutRule = aboutSlide1.querySelector('.about-col__rule')
          const aboutCopy = aboutSlide1.querySelectorAll(
            '.about-eyebrow, .about-col__heading, .about-col__text, .about-story-cta'
          )

          registerEntranceReveal(
            aboutCol,
            () => {
              gsap.fromTo(
                aboutCopy,
                { opacity: 0, y: 34 },
                {
                  opacity: 1,
                  y: 0,
                  duration: 0.86,
                  stagger: 0.12,
                  ease: LUXURY_EASE,
                  overwrite: 'auto',
                  clearProps: 'transform,opacity',
                }
              )
              if (aboutRule) {
                gsap.fromTo(
                  aboutRule,
                  { scaleX: 0, transformOrigin: 'left center' },
                  {
                    scaleX: 1,
                    duration: 0.7,
                    delay: 0.18,
                    ease: SOFT_EASE,
                    overwrite: 'auto',
                    clearProps: 'transform,transformOrigin',
                  }
                )
              }
            },
            { sectionKey: 'about' }
          )
        }

        // ------------------------------------------------------------------
        // 5. Contact & Reservation Inquiry
        //    - Left: CONTACT US, Get in Touch, and 4 contact rows animate in.
        //    - Right: Reservation Inquiry form (.inquiry-card) stays 100% static.
        // ------------------------------------------------------------------
        const contactSection = root.querySelector('#contact')
        if (contactSection) {
          const contactInfoCol = contactSection.querySelector('.contact-info-col') || contactSection
          const contactTargets = contactInfoCol.querySelectorAll(
            '.section-eyebrow, .section-heading, .contact-list__item'
          )
          animateTextSequence(contactTargets, contactInfoCol, {
            y: 32,
            duration: 0.85,
            stagger: 0.1,
            sectionKey: 'contact',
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
        }

        // ------------------------------------------------------------------
        // 6. Footer (Brand, Tagline, Column Headings, Links & Copyright)
        // ------------------------------------------------------------------
        const footer = root.querySelector('.landing-footer')
        if (footer) {
          const footerTargets = footer.querySelectorAll(
            '.landing-footer__brand, .landing-footer__tagline, .landing-footer__heading, .landing-footer__list li, .landing-footer__copy'
          )
          animateTextSequence(footerTargets, footer, {
            y: 24,
            duration: 0.78,
            stagger: 0.05,
          })
        }

        return () => {
          sectionReplayers.clear()
          playHeroEntranceFn = null
          if (observer) {
            observer.disconnect()
            observer = null
          }
        }
      }, root)

      // Recalculate parallax offsets after fonts/initial paint settle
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
      cleanup()
    }
  }

  function cleanup() {
    if (refreshRafId !== null) {
      window.cancelAnimationFrame(refreshRafId)
      refreshRafId = null
    }
    if (navReplayTimer) {
      window.clearTimeout(navReplayTimer)
      navReplayTimer = null
    }
    if (aboutSlideTween) {
      aboutSlideTween.kill()
      aboutSlideTween = null
    }
    sectionReplayers.clear()
    playHeroEntranceFn = null
    if (observer) {
      observer.disconnect()
      observer = null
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

  return {
    replaySection,
  }
}
