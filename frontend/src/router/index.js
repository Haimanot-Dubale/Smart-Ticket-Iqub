import Vue from 'vue'
import Router from 'vue-router'
import Layout from '@/layout'

Vue.use(Router)

const page = (path, name, title, icon, component, extra = {}) => ({
  path,
  component: Layout,
  children: [{ path: '', name, component, meta: { title, icon, noCache: true }}],
  ...extra
})

export const constantRoutes = [
  {
    path: '/redirect',
    component: Layout,
    hidden: true,
    children: [{ path: '/redirect/:path(.*)', component: () => import('@/views/redirect/index') }]
  },
  { path: '/login', component: () => import('@/views/login/index'), hidden: true },
  { path: '/results/:code', component: () => import('@/views/iqub/results'), meta: { public: true, title: 'Results' }, hidden: true },
  { path: '/check/:ref?', component: () => import('@/views/iqub/check'), meta: { public: true, title: 'Check my ticket' }, hidden: true },
  { path: '/a/:code', component: () => import('@/views/shop/home'), meta: { public: true, title: 'Tickets' }, hidden: true },
  { path: '/a/:code/lottery/:lcode', component: () => import('@/views/shop/lottery'), meta: { public: true, title: 'Choose tickets' }, hidden: true },
  { path: '/a/:code/booking/:ref', component: () => import('@/views/shop/booking'), meta: { public: true, title: 'My booking' }, hidden: true },
  { path: '/404', component: () => import('@/views/error-page/404'), hidden: true },
  {
    path: '/',
    component: Layout,
    redirect: '/dashboard',
    children: [{
      path: 'dashboard',
      name: 'Dashboard',
      component: () => import('@/views/iqub/dashboard'),
      meta: { title: 'Dashboard', icon: 'dashboard', affix: true, noCache: true }
    }]
  },
  page('/active', 'Active', 'Active lotteries', 'list', () => import('@/views/iqub/lotteries')),
  page('/history', 'History', 'Draw history', 'documentation', () => import('@/views/iqub/history')),
  page('/sms', 'Sms', 'SMS log', 'message', () => import('@/views/iqub/sms')),
  {
    path: '/lottery',
    component: Layout,
    hidden: true,
    children: [{
      path: ':id(\\d+)',
      name: 'Tickets',
      component: () => import('@/views/iqub/tickets'),
      meta: { title: 'Tickets', noCache: true, activeMenu: '/active' }
    }]
  },
  page('/password', 'Password', 'Change password', 'password', () => import('@/views/iqub/password'), { hidden: true })
]

export const asyncRoutes = [
  {
    path: '/accounts',
    component: Layout,
    children: [{
      path: '',
      name: 'Accounts',
      component: () => import('@/views/iqub/agents'),
      meta: { title: 'Accounts', icon: 'peoples', noCache: true, roles: ['admin', 'super_admin'] }
    }]
  },
  {
    path: '/bookings',
    component: Layout,
    children: [{
      path: '',
      name: 'Bookings',
      component: () => import('@/views/iqub/bookings'),
      meta: { title: 'Customer bookings', icon: 'shopping', noCache: true, roles: ['agent'] }
    }]
  },
  {
    path: '/shop-settings',
    component: Layout,
    children: [{
      path: '',
      name: 'ShopSettings',
      component: () => import('@/views/iqub/shopSettings'),
      meta: { title: 'My customer page', icon: 'link', noCache: true, roles: ['agent'] }
    }]
  },
  {
    path: '/sms-settings',
    component: Layout,
    children: [{
      path: '',
      name: 'SmsSettings',
      component: () => import('@/views/iqub/smsSettings'),
      meta: { title: 'SMS settings', icon: 'component', noCache: true, roles: ['super_admin'] }
    }]
  },
  { path: '*', redirect: '/404', hidden: true }
]

const createRouter = () => new Router({
  scrollBehavior: () => ({ y: 0 }),
  routes: constantRoutes
})

const router = createRouter()

export function resetRouter() {
  router.matcher = createRouter().matcher
}

export default router
