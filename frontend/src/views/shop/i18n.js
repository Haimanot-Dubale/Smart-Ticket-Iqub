// Customer pages: Amharic first, English on the toggle.
const dict = {
  am: {
    buy: 'ቲኬት ቁረጥ', lotteries: 'ንቁ ዕጣዎች', noLottery: 'አሁን ክፍት የሆነ ዕጣ የለም። በኋላ ይመለሱ።',
    round: 'ዙር', price: 'ዋጋ', drawDate: 'የዕጣ ቀን', prizes: 'ሽልማቶች', rank: 'ደረጃ', left: 'ቀሪ ቲኬት',
    choose: 'ቲኬት ምረጥ', results: 'የቅርብ ጊዜ ውጤቶች', winner: 'አሸናፊ', ticket: 'ቲኬት', phone: 'ስልክ ቁጥር',
    check: 'ቲኬቴን ፈትሽ', myBookings: 'የእኔ ቦታ ማስያዣዎች', refPlaceholder: 'የማስያዣ ቁጥር (ለምሳሌ K7QX2MAB)', open: 'ክፈት',
    notAvailable: 'ይህ ገጽ አይገኝም።', notAccepting: 'ይህ ኤጀንት ገና የክፍያ መረጃ አላስገባም። እባክዎ ኤጀንቱን ያነጋግሩ።',
    call: 'ኤጀንቱን ደውል', lang: 'English',
    available: 'ክፍት', waiting: 'ክፍያ በመጠበቅ ላይ', paid: 'የተከፈለ',
    pickHelp: 'አረንጓዴ ቲኬት ይንኩ። ቢጫ እና ቀይ ቲኬቶች መያዝ አይቻልም።', max: 'ከፍተኛ {n} ቲኬት',
    selected: 'የተመረጡ', total: 'ጠቅላላ', continue: 'ቀጥል', clear: 'አጽዳ',
    yourName: 'ሙሉ ስምዎ', yourPhone: 'ስልክ ቁጥርዎ', phoneHint: 'በ 9 (ኢትዮ ቴሌኮም) ወይም በ 7 (ሳፋሪኮም) ይጀምራል', book: 'ቲኬት ያዝ',
    badPhone: 'ስልክ ቁጥር 9 ወይም 7 ጀምሮ 9 አሃዝ መሆን አለበት።', badName: 'ስምዎን ያስገቡ።',
    taken: 'አንዳንድ ቲኬቶች አሁን ተይዘዋል። ገጹ ታድሷል፣ ሌላ ይምረጡ።',
    bookingRef: 'የማስያዣ ቁጥር', saveRef: 'ይህን ቁጥር ያስቀምጡ', timeLeft: 'ለመክፈል የቀረ ጊዜ', amount: 'የሚከፈል ብር',
    payTitle: 'ክፍያ', telebirr: 'በቴሌ ብር በኤጀንት ስልክ ቁጥር ይክፈሉ', cbe: 'በንግድ ባንክ በኤጀንት የሂሳብ ቁጥር ይክፈሉ', other: 'በሌላ ባንክ ይክፈሉ',
    holder: 'የሂሳብ ባለቤት', copy: 'ቅዳ', copied: 'ተቀድቷል',
    payExact: 'ትክክለኛውን መጠን ይክፈሉ፣ ከዚያ "ከፍያለሁ" ይጫኑ። ኤጀንቱ ክፍያውን ሲያረጋግጥ ኤስኤምኤስ ይደርስዎታል።',
    iPaid: 'ከፍያለሁ', method: 'የከፈሉበት መንገድ', txn: 'የግብይት ቁጥር (አማራጭ)', send: 'ላክ',
    claimed: 'ኤጀንቱ ክፍያዎን እስኪያረጋግጥ በመጠበቅ ላይ ነው። ይህ ገጽ በራሱ ይታደሳል።',
    cancel: 'ማስያዣውን ሰርዝ', cancelAsk: 'ይህን ማስያዣ መሰረዝ ይፈልጋሉ? ቲኬቶቹ ለሌሎች ይለቀቃሉ።',
    confirmed: 'ክፍያዎ ተረጋግጧል! ቲኬቶችዎ ተሽጠዋል።', rejected: 'ማስያዣው ተቀባይነት አላገኘም።', expired: 'ጊዜው አልፏል፣ ቲኬቶቹ ተለቀዋል።', cancelled: 'ማስያዣው ተሰርዟል።',
    step1: 'ተይዟል', step2: 'ይክፈሉ', step3: 'ኤጀንቱ ያረጋግጣል', back: 'ወደ ዋና ገጽ', checkTicket: 'ቲኬት ፈትሽ',
    reason: 'ምክንያት', byAgent: 'ኤጀንት', moreTickets: 'ተጨማሪ ቲኬት ቁረጥ'
  },
  en: {
    buy: 'Buy ticket', lotteries: 'Active lotteries', noLottery: 'No lottery is open right now. Please come back later.',
    round: 'Round', price: 'Price', drawDate: 'Draw date', prizes: 'Prizes', rank: 'Rank', left: 'tickets left',
    choose: 'Choose tickets', results: 'Latest results', winner: 'Winner', ticket: 'Ticket', phone: 'Phone',
    check: 'Check my ticket', myBookings: 'My bookings', refPlaceholder: 'Booking reference (example K7QX2MAB)', open: 'Open',
    notAvailable: 'This page is not available.', notAccepting: 'This agent has not added payment details yet. Please call the agent.',
    call: 'Call the agent', lang: 'አማርኛ',
    available: 'Available', waiting: 'Booked, waiting for payment', paid: 'Paid',
    pickHelp: 'Tap a green ticket. Yellow and red tickets cannot be booked.', max: 'Up to {n} tickets',
    selected: 'Selected', total: 'Total', continue: 'Continue', clear: 'Clear',
    yourName: 'Your full name', yourPhone: 'Your phone number', phoneHint: 'Starts with 9 (Ethio telecom) or 7 (Safaricom)', book: 'Book tickets',
    badPhone: 'Phone must be 9 digits starting with 9 or 7.', badName: 'Please enter your name.',
    taken: 'Some tickets were just taken. The page is refreshed, please choose others.',
    bookingRef: 'Booking reference', saveRef: 'Keep this reference', timeLeft: 'Time left to pay', amount: 'Amount to pay',
    payTitle: 'Payment', telebirr: 'Pay by Telebirr to the agent phone number', cbe: 'Pay by Commercial Bank of Ethiopia to the agent account', other: 'Pay by another bank',
    holder: 'Account holder', copy: 'Copy', copied: 'Copied',
    payExact: 'Pay the exact amount, then press "I have paid". You get an SMS when the agent confirms the payment.',
    iPaid: 'I have paid', method: 'How did you pay?', txn: 'Transaction number (optional)', send: 'Send',
    claimed: 'Waiting for the agent to confirm your payment. This page refreshes by itself.',
    cancel: 'Cancel booking', cancelAsk: 'Cancel this booking? The tickets go back to other customers.',
    confirmed: 'Payment confirmed! Your tickets are sold to you.', rejected: 'This booking was not accepted.', expired: 'Time is up. The tickets were released.', cancelled: 'This booking was cancelled.',
    step1: 'Booked', step2: 'Pay', step3: 'Agent confirms', back: 'Back to main page', checkTicket: 'Check ticket',
    reason: 'Reason', byAgent: 'Agent', moreTickets: 'Buy more tickets'
  }
}

function load() {
  try { return localStorage.getItem('iqub_lang') === 'en' ? 'en' : 'am' } catch (e) { return 'am' }
}

export default {
  data() { return { lang: load() }},
  methods: {
    t(key, vars) {
      let text = (dict[this.lang] && dict[this.lang][key]) || dict.en[key] || key
      Object.keys(vars || {}).forEach(k => { text = text.replace('{' + k + '}', vars[k]) })
      return text
    },
    toggleLang() {
      this.lang = this.lang === 'am' ? 'en' : 'am'
      try { localStorage.setItem('iqub_lang', this.lang) } catch (e) { /* private mode */ }
    }
  }
}

export const remember = {
  get(key, fallback) { try { return JSON.parse(localStorage.getItem(key)) || fallback } catch (e) { return fallback } },
  set(key, value) { try { localStorage.setItem(key, JSON.stringify(value)) } catch (e) { /* ignore */ } }
}
