<template>
  <div v-loading="!lottery" class="app-container">
    <template v-if="lottery">
      <h2>{{ lottery.name }} <el-tag>Round {{ lottery.round_no }}</el-tag> <el-tag v-if="drawn" type="info">Draw completed</el-tag></h2>
      <div class="toolbar">
        <el-input v-model="search" placeholder="Find number, name or phone" clearable style="width:240px" />
        <el-radio-group v-model="filter" size="small">
          <el-radio-button label="all">All {{ lottery.ticket_count }}</el-radio-button>
          <el-radio-button label="available">Available {{ count('available') }}</el-radio-button>
          <el-radio-button label="reserved">Unpaid {{ count('reserved') }}</el-radio-button>
          <el-radio-button label="paid">Paid {{ count('paid') }}</el-radio-button>
        </el-radio-group>
        <el-button size="small" icon="el-icon-refresh" @click="load">Reload</el-button>
        <el-button size="small" icon="el-icon-download" @click="download">CSV</el-button>
        <el-button v-if="canSell" type="danger" size="small" @click="$refs.draw.open()">Draw completed</el-button>
        <el-button v-if="drawn" type="primary" size="small" icon="el-icon-s-promotion" @click="$refs.announce.open(lottery)">Announce winners</el-button>
      </div>

      <el-alert v-if="drawn" :closable="false" type="success" style="margin-bottom:12px" :title="winnerText" />

      <el-pagination
        v-if="matching.length > pageSize"
        small
        layout="prev, pager, next, total"
        :page-size="pageSize"
        :total="matching.length"
        :current-page.sync="page"
        style="margin-bottom:12px"
      />
      <div class="grid">
        <button
          v-for="t in visibleTickets"
          :key="t.id"
          type="button"
          :class="['ticket', t.status, { overdue: overdue(t) }]"
          :title="t.buyer_name ? `${t.buyer_name} ${t.buyer_phone}` : 'Available'"
          @click="open(t)"
        >
          {{ t.number }}
          <small>{{ overdue(t) ? 'OVERDUE' : labels[t.status] }}</small>
        </button>
      </div>

      <el-pagination
        v-if="matching.length > pageSize"
        small
        layout="prev, pager, next"
        :page-size="pageSize"
        :total="matching.length"
        :current-page.sync="page"
        style="margin-top:12px"
      />

      <el-dialog :title="`Ticket #${current.number}`" :visible.sync="dialog" width="440px">
        <el-form label-position="top" @submit.native.prevent="save">
          <el-form-item label="Phone number" :error="phoneError">
            <el-input :value="form.phone" :disabled="!canSell" placeholder="9XXXXXXXX or 7XXXXXXXX" inputmode="numeric" @input="setPhone">
              <template slot="prepend">+251</template>
            </el-input>
            <small v-if="network">{{ network }}</small>
          </el-form-item>
          <el-alert v-for="w in warnings" :key="w" :title="w" type="warning" :closable="false" style="margin-bottom:8px" />
          <div v-if="canSell && buyer.names.length" style="margin-bottom:12px">
            Known buyer:
            <el-button v-for="n in buyer.names" :key="n" size="mini" @click="form.name = n">{{ n }}</el-button>
          </div>
          <el-form-item label="Buyer name"><el-input v-model="form.name" :disabled="!canSell" maxlength="100" /></el-form-item>
          <el-form-item label="Payment">
            <el-radio-group v-model="form.status" :disabled="!canSell">
              <el-radio label="paid">Booked and paid</el-radio>
              <el-radio label="reserved">Booked, not paid</el-radio>
            </el-radio-group>
          </el-form-item>
        </el-form>
        <el-collapse v-if="history.length">
          <el-collapse-item title="Ticket history">
            <p v-for="h in history" :key="h.id">
              {{ dateTime(h.created_at) }}: {{ h.action }}
              <span v-if="h.changes && h.changes.before && h.changes.before.buyer_name">(was {{ h.changes.before.buyer_name }}, {{ h.changes.before.status }})</span>
              <span v-if="h.changes && h.changes.reason">, reason: {{ h.changes.reason }}</span>
            </p>
          </el-collapse-item>
        </el-collapse>
        <span v-if="canSell" slot="footer">
          <el-button v-if="current.status !== 'available'" type="danger" plain @click="release">Cancel booking</el-button>
          <el-button v-if="current.status === 'reserved'" type="warning" plain @click="remind">Send reminder</el-button>
          <el-button type="primary" :loading="saving" :disabled="!valid" @click="save">
            {{ current.status === 'available' ? 'Activate and send SMS' : 'Save changes' }}
          </el-button>
        </span>
      </el-dialog>

      <draw-dialog ref="draw" :lottery="lottery" @completed="load" />
      <announce-dialog ref="announce" />
    </template>
  </div>
</template>

<script>
import { lottery, saveTicket, releaseTicket, remindTicket, ticketHistory, findBuyer, exportCsv, dateTime } from '@/api/iqub'
import DrawDialog from './components/DrawDialog'
import AnnounceDialog from './components/AnnounceDialog'

export default {
  name: 'Tickets',
  components: { DrawDialog, AnnounceDialog },
  data() {
    return {
      lottery: null, page: 1, pageSize: 300, search: '', filter: 'all', dialog: false, saving: false, timer: null,
      current: {}, form: { name: '', phone: '', status: 'paid' }, history: [],
      buyer: { names: [], numbers: [] },
      labels: { available: 'free', reserved: 'unpaid', paid: 'paid' }
    }
  },
  computed: {
    drawn() { return this.lottery.status === 'drawn' },
    canSell() { return !this.drawn && this.lottery.agent_id === this.$store.getters.user.id },
    // Only tickets with a story come from the server; untouched available ones are made here.
    taken() {
      const map = {}
      this.lottery.tickets.forEach(t => { map[t.number] = t })
      return map
    },
    // The ticket numbers that match the filter and the search box (a plain list of numbers, light even for 100,000).
    matching() {
      const q = this.search.trim().toLowerCase()
      const total = this.lottery.ticket_count
      const want = n => {
        const st = (this.taken[n] || {}).status || 'available'
        return this.filter === 'all' || st === this.filter
      }
      let numbers = []
      if (!q) {
        for (let n = 1; n <= total; n++) if (want(n)) numbers.push(n)
        return numbers
      }
      const set = {}
      if (/^\d+$/.test(q) && Number(q) >= 1 && Number(q) <= total) set[Number(q)] = true
      this.lottery.tickets.forEach(t => {
        if ((t.buyer_name || '').toLowerCase().includes(q) || (q.length >= 4 && (t.buyer_phone || '').includes(q.replace(/^0/, '')))) set[t.number] = true
      })
      numbers = Object.keys(set).map(Number).filter(want).sort((a, b) => a - b)
      return numbers
    },
    visibleTickets() {
      const from = (this.page - 1) * this.pageSize
      return this.matching.slice(from, from + this.pageSize).map(n => this.taken[n] || {
        id: 'n' + n, number: n, status: 'available', buyer_name: null, buyer_phone: null, reserved_at: null, paid_at: null, version: 0
      })
    },
    winnerText() {
      return 'Winners: ' + this.lottery.winners.map(w => `rank ${w.rank} ticket #${w.ticket.number} (${w.ticket.buyer_name})`).join(', ')
    },
    validPhone() { return /^[79]\d{8}$/.test(this.form.phone) },
    phoneError() {
      return this.form.phone && !/^[79]/.test(this.form.phone) ? 'Number must start with 9 or 7' : ''
    },
    network() {
      return { 9: 'Ethio telecom', 7: 'Safaricom' }[this.form.phone[0]] || ''
    },
    valid() { return this.validPhone && this.form.name.trim().length >= 2 },
    warnings() {
      const list = []
      const others = this.buyer.numbers.filter(n => n !== this.current.number)
      if (others.length) list.push(`This phone already holds ticket(s) ${others.join(', ')} in this round.`)
      const name = this.form.name.trim().toLowerCase()
      if (name && this.buyer.names.length && !this.buyer.names.some(n => n.toLowerCase() === name)) {
        list.push('This phone was used with a different name before. Check the number.')
      }
      return list
    }
  },
  watch: {
    filter() { this.page = 1 },
    search() { this.page = 1 }
  },
  created() {
    this.load()
    this.timer = setInterval(() => { if (!this.dialog && !document.hidden) this.load() }, 30000)
  },
  beforeDestroy() { clearInterval(this.timer) },
  methods: {
    dateTime,
    async load() {
      this.lottery = await lottery(this.$route.params.id)
    },
    count(status) {
      const used = this.lottery.tickets.filter(t => t.status !== 'available')
      return status === 'available' ? this.lottery.ticket_count - used.length : used.filter(t => t.status === status).length
    },
    overdue(t) {
      return !this.drawn && t.status === 'reserved' &&
        Date.now() - new Date(t.reserved_at) > this.lottery.hold_hours * 3600000
    },
    async open(t) {
      if (t.status === 'available' && !this.canSell) return
      this.current = t
      this.form = {
        name: t.buyer_name || '',
        phone: (t.buyer_phone || '').replace('+251', ''),
        status: t.status === 'available' ? 'paid' : t.status
      }
      this.buyer = { names: [], numbers: [] }
      this.history = []
      this.dialog = true
      if (this.validPhone) this.lookup()
      this.history = await ticketHistory(this.lottery.id, t.number)
    },
    setPhone(value) {
      let digits = value.replace(/\D/g, '')
      if (digits.length > 9) digits = digits.replace(/^251/, '')
      this.form.phone = digits.replace(/^0+/, '').slice(0, 9)
      this.buyer = { names: [], numbers: [] }
      if (this.validPhone) this.lookup()
    },
    async lookup() {
      if (!this.canSell) return
      const phone = this.form.phone
      const result = await findBuyer(this.lottery.id, phone)
      if (phone === this.form.phone) this.buyer = result
    },
    async save() {
      if (!this.canSell || !this.valid || this.saving) return
      await this.run(() => saveTicket(this.lottery.id, this.current.number, {
        status: this.form.status,
        buyer_name: this.form.name,
        buyer_phone: this.form.phone,
        version: this.current.version
      }))
    },
    async release() {
      const answer = await this.$prompt('Why is this booking cancelled? The buyer gets an SMS.', 'Cancel booking', {
        inputPattern: /\S{3,}/, inputErrorMessage: 'Write a short reason'
      }).catch(() => null)
      if (!answer) return
      await this.run(() => releaseTicket(this.lottery.id, this.current.number, { version: this.current.version, reason: answer.value }))
    },
    async remind() {
      await remindTicket(this.lottery.id, this.current.number)
      this.$message.success('Reminder queued')
    },
    async run(action) {
      this.saving = true
      try {
        await action()
        this.dialog = false
        this.$message.success('Saved')
      } catch (e) {
        if (e.response && [409, 423].includes(e.response.status)) this.dialog = false
      } finally {
        this.saving = false
        this.load()
      }
    },
    download() { exportCsv(this.lottery.id, this.lottery.public_code) }
  }
}
</script>

<style scoped>
.toolbar { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 16px; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(72px, 1fr)); gap: 8px; }
.ticket { border: 3px solid transparent; border-radius: 6px; padding: 10px 0; color: #fff; font-size: 18px; font-weight: 600; cursor: pointer; }
.ticket small { display: block; font-size: 10px; font-weight: 400; }
.available { background: #2e8b3d; }
.reserved { background: #f5c518; color: #222; }
.paid { background: #d32f2f; }
.overdue { border-color: #7a4b00; }
</style>
