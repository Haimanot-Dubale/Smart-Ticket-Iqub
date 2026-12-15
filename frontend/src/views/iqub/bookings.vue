<template>
  <div class="app-container">
    <div style="margin-bottom:12px;display:flex;justify-content:space-between;flex-wrap:wrap;gap:8px">
      <el-radio-group v-model="filter" @change="load">
        <el-radio-button label="pending">Waiting for me</el-radio-button>
        <el-radio-button label="all">All bookings</el-radio-button>
      </el-radio-group>
      <el-button icon="el-icon-refresh" @click="load">Refresh</el-button>
    </div>

    <el-alert v-if="!items.length" :title="filter === 'pending' ? 'No customer booking is waiting for you.' : 'No customer bookings yet. Share your customer page link (My customer page).'" type="info" :closable="false" />

    <el-table v-if="items.length" :data="items" border>
      <el-table-column label="Ref" width="110"><template slot-scope="{ row }"><b class="mono">{{ row.reference }}</b></template></el-table-column>
      <el-table-column label="Customer" min-width="150">
        <template slot-scope="{ row }">{{ row.customer_name }}<br><a :href="'tel:' + row.customer_phone">{{ row.customer_phone }}</a></template>
      </el-table-column>
      <el-table-column label="Lottery" min-width="130">
        <template slot-scope="{ row }">{{ row.lottery ? row.lottery.name + ' R' + row.lottery.round_no : '' }}</template>
      </el-table-column>
      <el-table-column label="Tickets" min-width="130">
        <template slot-scope="{ row }"><el-tag v-for="n in row.ticket_numbers" :key="n" size="mini" style="margin:1px">#{{ n }}</el-tag></template>
      </el-table-column>
      <el-table-column label="Amount" width="120"><template slot-scope="{ row }">{{ money(row.amount) }}</template></el-table-column>
      <el-table-column label="Payment" min-width="160">
        <template slot-scope="{ row }">
          <template v-if="row.paid_claimed_at">
            <el-tag type="success" size="small">Customer says PAID</el-tag><br>
            {{ methods[row.payment_method] }} <span v-if="row.payment_ref">· txn {{ row.payment_ref }}</span>
          </template>
          <el-tag v-else-if="row.status === 'pending'" type="info" size="small">Not paid yet</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="Status" width="130">
        <template slot-scope="{ row }">
          <el-tag :type="tag[row.status]">{{ row.status }}</el-tag>
          <div v-if="row.status === 'pending'" class="muted">{{ left(row) }}</div>
          <div v-else-if="row.note" class="muted">{{ row.note }}</div>
        </template>
      </el-table-column>
      <el-table-column label="Action" width="190" fixed="right">
        <template slot-scope="{ row }">
          <template v-if="row.status === 'pending'">
            <el-button type="success" size="mini" :loading="busy === row.id" @click="accept(row)">Accept</el-button>
            <el-button type="danger" size="mini" plain :disabled="busy === row.id" @click="reject(row)">Reject</el-button>
          </template>
        </template>
      </el-table-column>
    </el-table>

    <el-pagination v-if="last > 1" layout="prev, pager, next" :page-count="last" :current-page.sync="page" style="margin-top:12px" @current-change="load" />
  </div>
</template>

<script>
import { bookings, acceptBooking, rejectBooking, money } from '@/api/iqub'

export default {
  name: 'Bookings',
  data() {
    return {
      items: [], filter: 'pending', page: 1, last: 1, busy: null, now: Date.now(), timer: null,
      methods: { telebirr: 'Telebirr', cbe: 'CBE', other: 'Other bank' },
      tag: { pending: 'warning', confirmed: 'success', rejected: 'danger', expired: 'info', cancelled: 'info' }
    }
  },
  created() {
    this.load()
    this.timer = setInterval(() => { this.now = Date.now(); this.load() }, 15000)
  },
  beforeDestroy() { clearInterval(this.timer) },
  methods: {
    money,
    async load() {
      const res = await bookings({ status: this.filter, page: this.page })
      this.items = res.data
      this.last = res.last_page
    },
    left(row) {
      const s = Math.max(0, Math.floor((new Date(row.expires_at).getTime() - this.now) / 1000))
      return s >= 3600 ? Math.floor(s / 3600) + 'h ' + Math.floor((s % 3600) / 60) + 'm left' : Math.floor(s / 60) + ' min left'
    },
    async accept(row) {
      const ok = await this.$confirm(
        `Did ${money(row.amount)} from ${row.customer_name} arrive in your Telebirr or bank account? Accepting marks ${row.ticket_numbers.length} ticket(s) as PAID and sends the customer an SMS.`,
        'Accept booking ' + row.reference, { confirmButtonText: 'Yes, money received', type: 'warning' }
      ).catch(() => false)
      if (!ok) return
      this.busy = row.id
      try {
        await acceptBooking(row.id)
        this.$message.success('Accepted. The customer is notified by SMS.')
      } finally {
        this.busy = null
        this.load()
      }
    },
    async reject(row) {
      const res = await this.$prompt('Tell the customer why (optional). The tickets go back to green.', 'Reject booking ' + row.reference,
        { confirmButtonText: 'Reject', inputPlaceholder: 'Example: payment not received' }).catch(() => null)
      if (!res) return
      this.busy = row.id
      try {
        await rejectBooking(row.id, res.value)
        this.$message.success('Rejected. Tickets are available again.')
      } finally {
        this.busy = null
        this.load()
      }
    }
  }
}
</script>

<style scoped>
.mono { letter-spacing: 1px; font-family: monospace; }
.muted { color: #888; font-size: 12px; }
</style>
