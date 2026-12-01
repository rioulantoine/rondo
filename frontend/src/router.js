import { createRouter, createWebHistory } from 'vue-router'
import { session, loadSession, can } from './api'

const routes = [
  { path: '/bienvenue', component: () => import('./views/LandingView.vue'), meta: { public: true, entry: true } },
  { path: '/:page(mentions-legales|conditions|confidentialite)', component: () => import('./views/LegalView.vue'), meta: { public: true } },
  { path: '/connexion', component: () => import('./views/LoginView.vue'), meta: { public: true } },
  { path: '/qui', component: () => import('./views/IdentityView.vue'), meta: { needsRestaurant: true } },
  { path: '/', component: () => import('./views/HomeView.vue'), meta: { shell: true } },
  { path: '/registres', component: () => import('./views/RegistresView.vue'), meta: { shell: true } },
  { path: '/registres/:sp(cuisine|salle|bar)', component: () => import('./views/EspaceView.vue'), meta: { shell: true, permFromParam: 'sp' } },
  { path: '/pointer', component: () => import('./views/PointerView.vue'), meta: { shell: true } },
  { path: '/planning/modele', component: () => import('./views/ModeleView.vue'), meta: { shell: true } },
  { path: '/echanges', component: () => import('./views/EchangesView.vue'), meta: { shell: true } },
  { path: '/planning', component: () => import('./views/PlanningView.vue'), meta: { shell: true, wide: true } },
  { path: '/rh', component: () => import('./views/RhView.vue'), meta: { shell: true } },
  { path: '/registre-personnel', component: () => import('./views/RegistrePersonnelView.vue'), meta: { shell: true, owner: true, wide: true } },
  { path: '/feuilles', component: () => import('./views/FeuillesView.vue'), meta: { shell: true, owner: true } },
  { path: '/ma-feuille', component: () => import('./views/MaFeuilleView.vue'), meta: { shell: true } },
  { path: '/finances', component: () => import('./views/FinancesView.vue'), meta: { shell: true, wide: true } },
  { path: '/donnees', component: () => import('./views/DonneesView.vue'), meta: { shell: true, owner: true } },
  { path: '/equipe', component: () => import('./views/EquipeView.vue'), meta: { shell: true, owner: true } },
  { path: '/reservations', component: () => import('./views/ReservationsView.vue'), meta: { shell: true, perm: 'reservation', wide: true } },
  { path: '/r/:code', component: () => import('./views/PublicReservationView.vue'), meta: { public: true } },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

export const router = createRouter({ history: createWebHistory(), routes, scrollBehavior: () => ({ top: 0 }) })

router.beforeEach(async (to) => {
  if (!session.ready) await loadSession()
  // déjà connecté : pas de page d'accueil commerciale ni de connexion
  if (to.meta.public) return session.person && (to.meta.entry || to.path === '/connexion') ? '/' : true
  if (!session.restaurant) return '/bienvenue'
  if (to.meta.needsRestaurant) return true
  if (!session.person) return '/qui'
  if (to.meta.owner && !session.person.owner) return '/'
  if (to.meta.perm && !can(to.meta.perm)) return '/'
  if (to.meta.permFromParam && !can(to.params[to.meta.permFromParam])) return '/registres'
  return true
})
