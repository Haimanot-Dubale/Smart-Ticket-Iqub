import { login, logout, getInfo } from '@/api/user'
import { getToken, setToken, removeToken } from '@/utils/auth'
import { resetRouter } from '@/router'

const state = { token: getToken(), profile: null, name: '', roles: [] }

const mutations = {
  SET_TOKEN: (state, token) => { state.token = token },
  SET_PROFILE: (state, user) => {
    state.profile = user
    state.name = user ? user.name : ''
    state.roles = user ? [user.role] : []
  }
}

const actions = {
  async login({ commit }, { username, password }) {
    const { token } = await login({ username: username.trim(), password })
    commit('SET_TOKEN', token)
    setToken(token)
  },
  async getInfo({ commit }) {
    const user = await getInfo()
    commit('SET_PROFILE', user)
    return { roles: [user.role] }
  },
  async logout({ dispatch }) {
    await logout().catch(() => {})
    await dispatch('resetToken')
    resetRouter()
    dispatch('tagsView/delAllViews', null, { root: true })
  },
  resetToken({ commit }) {
    commit('SET_TOKEN', '')
    commit('SET_PROFILE', null)
    removeToken()
  }
}

export default { namespaced: true, state, mutations, actions }
