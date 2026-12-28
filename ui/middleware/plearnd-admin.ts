export default defineNuxtRouteMiddleware(async (to, from) => {
  const authStore = useAuthStore()

  // Check if user is authenticated
  if (!authStore.isAuthenticated) {
    return navigateTo('/auth')
  }

  // Hard load / new tab → Pinia starts empty, so user is null even with a
  // valid token (plugins/auth.ts only fetches on app:mounted, after the
  // first middleware run). Fetch before checking the admin flags.
  if (!authStore.user) {
    try {
      await authStore.fetchUser()
    } catch {
      return navigateTo('/auth')
    }
  }

  // Check if user is a Plearnd Admin
  if (!authStore.user?.is_plearnd_admin && !authStore.user?.is_super_admin) {
    // Redirect to home page with error
    return navigateTo('/?error=unauthorized')
  }
})
