import router from './router'
import store from './store'
import NProgress from 'nprogress'
import 'nprogress/nprogress.css'
import { getToken } from '@/utils/auth'
import getPageTitle from '@/utils/get-page-title'

NProgress.configure({ showSpinner: false })

router.beforeEach(async(to, from, next) => {
  NProgress.start()
  document.title = getPageTitle(to.meta.title)

  if (to.matched.some(r => r.meta.public)) return next()

  if (!getToken()) {
    if (to.path === '/login') return next()
    NProgress.done()
    return next(`/login?redirect=${to.path}`)
  }
  if (to.path === '/login') {
    NProgress.done()
    return next('/')
  }

  if (!store.getters.roles.length) {
    try {
      const { roles } = await store.dispatch('user/getInfo')
      router.addRoutes(await store.dispatch('permission/generateRoutes', roles))
      return next({ ...to, replace: true })
    } catch (error) {
      await store.dispatch('user/resetToken')
      NProgress.done()
      return next(`/login?redirect=${to.path}`)
    }
  }

  if (store.getters.user.must_change_password && to.path !== '/password') {
    NProgress.done()
    return next('/password')
  }
  next()
})

router.afterEach(() => NProgress.done())
