import axios from 'axios'
import { Message } from 'element-ui'
import { getToken, removeToken } from '@/utils/auth'

const service = axios.create({
  baseURL: process.env.VUE_APP_BASE_API,
  timeout: 20000,
  headers: { Accept: 'application/json' }
})

service.interceptors.request.use(config => {
  const token = getToken()
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})

service.interceptors.response.use(
  response => response.data,
  error => {
    const status = error.response && error.response.status
    const message = (error.response && error.response.data && error.response.data.message) || error.message
    if (error.config && (error.config.silent || /\/public\//.test(error.config.url || ''))) {
      // the screen shows its own message
    } else if (status === 401 && getToken()) {
      removeToken()
      location.reload()
    } else {
      Message({ message, type: 'error', duration: 6000 })
    }
    return Promise.reject(error)
  }
)

export default service
