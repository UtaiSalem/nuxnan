import PrimeVue from 'primevue/config'
import Aura from '@primeuix/themes/aura'
// PrimeVue components use `pi pi-*` icons (Button icon="pi pi-eye" etc.)
import 'primeicons/primeicons.css'

export default defineNuxtPlugin((nuxtApp) => {
  nuxtApp.vueApp.use(PrimeVue, {
    ripple: true,
    inputVariant: 'filled',
    // Without a preset PrimeVue v4 only injects structural CSS: a Dialog
    // panel gets no background/padding/border, so its text floats over the
    // page (and Button severity/size, Select etc. are unstyled too).
    theme: {
      preset: Aura,
      options: {
        // Match @nuxtjs/color-mode (classSuffix: '' → <html class="dark">)
        darkModeSelector: '.dark',
      },
    },
  })
})
