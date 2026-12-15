const ordinal = n => ['1st', '2nd', '3rd'][n - 1] || n + 'th'
const maskName = name => (name || '').slice(0, 2) + '***'
const maskPhone = phone => (phone || '').slice(0, 6) + '****' + (phone || '').slice(-3)

export function resultsLink(lottery) {
  return location.origin + '/#/results/' + lottery.public_code
}

export function winnerLines(lottery) {
  return lottery.winners.map(w => {
    const prize = (lottery.prizes.find(p => p.rank === w.rank) || {}).description
    return w.rank + '. Ticket #' + w.ticket.number + ', ' + maskName(w.ticket.buyer_name) +
      ' (' + maskPhone(w.ticket.buyer_phone) + ')' + (prize ? ', ' + prize : '')
  })
}

export function announceText(lottery) {
  return [
    lottery.name + ' Round ' + lottery.round_no + ': draw result',
    '',
    ...winnerLines(lottery),
    '',
    'See the full result: ' + resultsLink(lottery),
    'Check your ticket with the reference from your SMS: ' + location.origin + '/#/check'
  ].join('\n')
}

export function shareUrls(lottery) {
  const link = encodeURIComponent(resultsLink(lottery))
  const text = encodeURIComponent(announceText(lottery))
  return {
    telegram: 'https://t.me/share/url?url=' + link + '&text=' + encodeURIComponent(lottery.name + ' Round ' + lottery.round_no + ': draw result'),
    facebook: 'https://www.facebook.com/sharer/sharer.php?u=' + link,
    whatsapp: 'https://wa.me/?text=' + text
  }
}

/** Draws a 1080x1350 picture of the result (good for TikTok, Facebook and Telegram posts). Returns a PNG blob. */
export function drawCard(lottery) {
  const canvas = document.createElement('canvas')
  canvas.width = 1080
  canvas.height = 1350
  const c = canvas.getContext('2d')
  const g = c.createLinearGradient(0, 0, 0, 1350)
  g.addColorStop(0, '#1f2d3d')
  g.addColorStop(1, '#0b6b3a')
  c.fillStyle = g
  c.fillRect(0, 0, 1080, 1350)

  c.textAlign = 'center'
  c.fillStyle = '#ffd54a'
  c.font = 'bold 54px sans-serif'
  c.fillText('DRAW RESULT', 540, 150)
  c.fillStyle = '#ffffff'
  c.font = 'bold 72px sans-serif'
  c.fillText(lottery.name.slice(0, 22), 540, 260)
  c.font = '48px sans-serif'
  c.fillText('Round ' + lottery.round_no, 540, 335)

  let y = 470
  lottery.winners.slice(0, 5).forEach(w => {
    const prize = (lottery.prizes.find(p => p.rank === w.rank) || {}).description || ''
    c.fillStyle = 'rgba(255,255,255,0.12)'
    c.fillRect(70, y - 80, 940, 160)
    c.textAlign = 'left'
    c.fillStyle = '#ffd54a'
    c.font = 'bold 44px sans-serif'
    c.fillText(ordinal(w.rank) + ' prize', 100, y - 20)
    c.fillStyle = '#ffffff'
    c.font = 'bold 60px sans-serif'
    c.fillText('Ticket #' + w.ticket.number, 100, y + 50)
    c.textAlign = 'right'
    c.font = '38px sans-serif'
    c.fillText(maskName(w.ticket.buyer_name) + '  ' + maskPhone(w.ticket.buyer_phone), 985, y - 20)
    c.fillStyle = '#ffd54a'
    c.fillText(prize.slice(0, 26), 985, y + 50)
    y += 190
  })

  c.textAlign = 'center'
  c.fillStyle = '#ffffff'
  c.font = '34px sans-serif'
  c.fillText('Full result: ' + resultsLink(lottery).replace(/^https?:\/\//, ''), 540, 1290)
  return new Promise(resolve => canvas.toBlob(resolve, 'image/png'))
}
