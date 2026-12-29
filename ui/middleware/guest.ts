import { safeReturnPath } from '~/utils/authReturn'

export default defineNuxtRouteMiddleware((to, from) => {
  const authStore = useAuthStore()

  // If user is already authenticated, redirect to newsfeed
  if (authStore.isAuthenticated) {
    return navigateTo(safeReturnPath(to.query.return) || '/play/newsfeed')
  }
})
