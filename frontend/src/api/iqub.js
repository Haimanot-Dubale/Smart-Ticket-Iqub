import request from '@/utils/request'

export const dashboard = () => request.get('/dashboard')
export const lotteries = status => request.get('/lotteries', { params: { status }})
export const lottery = id => request.get(`/lotteries/${id}`)
export const nextRound = params => request.get('/lotteries/next-round', { params })
export const createLottery = data => request.post('/lotteries', data)
export const updateLottery = (id, data) => request.put(`/lotteries/${id}`, data)
export const deleteLottery = id => request.delete(`/lotteries/${id}`)

export const saveTicket = (id, number, data) => request.put(`/lotteries/${id}/tickets/${number}`, data)
export const releaseTicket = (id, number, data) => request.post(`/lotteries/${id}/tickets/${number}/release`, data)
export const remindTicket = (id, number) => request.post(`/lotteries/${id}/tickets/${number}/remind`)
export const ticketHistory = (id, number) => request.get(`/lotteries/${id}/tickets/${number}/history`)
export const findBuyer = (id, phone) => request.get(`/lotteries/${id}/buyer`, { params: { phone }})

export const previewDraw = (id, winners) => request.post(`/lotteries/${id}/draw/preview`, { winners })
export const completeDraw = (id, data) => request.post(`/lotteries/${id}/draw/complete`, data)

export const smsLog = params => request.get('/sms', { params })
export const retrySms = id => request.post(`/sms/${id}/retry`)
export const smsSettings = () => request.get('/sms-settings')
export const addSmsProvider = label => request.post('/sms-settings/providers', { label })
export const saveSmsProvider = (id, data) => request.put(`/sms-settings/providers/${id}`, data)
export const deleteSmsProvider = id => request.delete(`/sms-settings/providers/${id}`)
export const testSmsProvider = (id, phone) => request.post(`/sms-settings/providers/${id}/test`, { phone })
export const saveSmsTemplate = (key, data) => request.put(`/sms-settings/templates/${key}`, data)
export const announceSettings = () => request.get('/announce-settings')
export const saveAnnounceSettings = data => request.put('/announce-settings', data)
export const testAnnounce = () => request.post('/announce-settings/test')
export const postAnnouncement = id => request.post(`/lotteries/${id}/announce`)
export const checkTicket = ref => request.get('/public/check/' + encodeURIComponent(ref))
export const publicResults = code => request.get(`/public/results/${code}`)

export const bookings = params => request.get('/bookings', { params })
export const bookingSummary = () => request.get('/bookings/summary', { silent: true })
export const acceptBooking = id => request.post(`/bookings/${id}/accept`)
export const rejectBooking = (id, note) => request.post(`/bookings/${id}/reject`, { note })
export const shopSettings = () => request.get('/shop-settings')
export const saveShopSettings = data => request.put('/shop-settings', data)

const shop = code => `/public/shop/${encodeURIComponent(code)}`
export const shopHome = code => request.get(shop(code))
export const shopLottery = (code, lcode) => request.get(`${shop(code)}/lotteries/${lcode}`)
export const shopBook = (code, lcode, data) => request.post(`${shop(code)}/lotteries/${lcode}/book`, data)
export const shopBooking = (code, ref) => request.get(`${shop(code)}/bookings/${encodeURIComponent(ref)}`)
export const shopPaid = (code, ref, data) => request.post(`${shop(code)}/bookings/${encodeURIComponent(ref)}/paid`, data)
export const shopCancel = (code, ref) => request.post(`${shop(code)}/bookings/${encodeURIComponent(ref)}/cancel`)

export const users = () => request.get('/users')
export const createUser = data => request.post('/users', data)
export const setUserActive = (id, isActive) => request.patch(`/users/${id}/active`, { is_active: isActive })
export const resetUserPassword = id => request.post(`/users/${id}/reset-password`)

export async function exportCsv(id, code) {
  const blob = await request.get(`/lotteries/${id}/export`, { responseType: 'blob' })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `lottery-${code}.csv`
  link.click()
  URL.revokeObjectURL(link.href)
}

export const money = value => `${Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2 })} ETB`
export const dateTime = value => value ? new Date(value).toLocaleString('en-GB', { timeZone: 'Africa/Addis_Ababa' }) : '-'
