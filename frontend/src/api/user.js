import request from '@/utils/request'

export const login = data => request.post('/login', data)
export const getInfo = () => request.get('/me')
export const logout = () => request.post('/logout')
export const changePassword = data => request.post('/password', data)
