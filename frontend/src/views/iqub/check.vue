<template>
  <div class="wrap">
    <h2>Check my ticket</h2>
    <p style="color:#606266">Enter the reference from your SMS, for example <b>K7QX2MAB-25</b>.</p>
    <el-form @submit.native.prevent="check">
      <el-input v-model="ref" placeholder="Reference" clearable maxlength="20" @input="error = ''">
        <el-button slot="append" native-type="submit" :loading="loading" :disabled="!ref.trim()" @click="check">Check</el-button>
      </el-input>
    </el-form>
    <el-alert v-if="error" :title="error" type="error" show-icon :closable="false" style="margin-top:12px" />

    <template v-if="data">
      <el-card shadow="never" style="margin-top:16px">
        <h3 style="margin-top:0">{{ data.lottery.name }} <el-tag size="small">Round {{ data.lottery.round_no }}</el-tag></h3>
        <p>Organised by <b>{{ data.lottery.owner }}</b>. Ticket price {{ money(data.lottery.price) }}.</p>
        <p>
          Your ticket: <b>#{{ data.ticket.number }}</b>
          <el-tag :type="ticketType" size="small" style="margin-left:6px">{{ ticketText }}</el-tag>
        </p>
        <p v-if="data.ticket.name">Registered to {{ data.ticket.name }} ({{ data.ticket.phone }})</p>
      </el-card>

      <template v-if="data.result">
        <el-alert
          v-if="data.result.you_won" type="success" show-icon :closable="false" style="margin-top:12px"
          :title="'Congratulations! Your ticket won prize rank ' + data.result.rank + (data.result.prize ? ': ' + data.result.prize : '') + '. Contact the organiser to receive it.'"
        />
        <el-alert
          v-else type="info" show-icon :closable="false" style="margin-top:12px"
          :title="data.ticket.status === 'paid' ? 'The draw is completed. Your ticket did not win this time.' : 'The draw is completed. This ticket was not paid, so it could not win.'"
        />
        <h3>Winners (drawn {{ dateTime(data.lottery.drawn_at) }})</h3>
        <el-table :data="data.result.winners" border size="small">
          <el-table-column prop="rank" label="Rank" width="60" />
          <el-table-column prop="number" label="Ticket" width="80" />
          <el-table-column prop="prize" label="Prize" />
          <el-table-column prop="name" label="Winner" width="90" />
          <el-table-column prop="phone" label="Phone" width="130" />
        </el-table>
      </template>

      <template v-else>
        <el-alert type="warning" show-icon :closable="false" style="margin-top:12px"
                  :title="'The draw is not completed yet.' + (data.lottery.draw_date ? ' Planned date: ' + data.lottery.draw_date + '.' : '')" />
        <h3>Ticket sales progress</h3>
        <el-progress :percentage="percent" :stroke-width="18" text-inside />
        <p>
          {{ data.lottery.paid }} paid, {{ data.lottery.reserved }} booked and not paid,
          {{ data.lottery.ticket_count - data.lottery.paid - data.lottery.reserved }} available
          of {{ data.lottery.ticket_count }} tickets.
        </p>
        <p v-if="data.ticket.status === 'reserved'" style="color:#b88230">
          Your ticket is booked but not paid. Pay the organiser to be included in the draw.
        </p>
      </template>
    </template>
  </div>
</template>

<script>
import { checkTicket, money, dateTime } from '@/api/iqub'

export default {
  name: 'Check',
  data() {
    return { ref: this.$route.params.ref || '', data: null, error: '', loading: false }
  },
  computed: {
    percent() { return Math.floor(this.data.lottery.paid * 100 / this.data.lottery.ticket_count) },
    ticketType() { return { paid: 'success', reserved: 'warning', available: 'info' }[this.data.ticket.status] },
    ticketText() {
      return { paid: 'Booked and paid', reserved: 'Booked, not paid', available: 'Not booked (cancelled)' }[this.data.ticket.status]
    }
  },
  created() { if (this.ref) this.check() },
  methods: {
    money,
    dateTime,
    async check() {
      this.loading = true
      this.data = null
      this.error = ''
      try {
        this.data = await checkTicket(this.ref.trim())
      } catch (e) {
        this.error = (e.response && e.response.status === 429)
          ? 'Too many tries. Wait a minute and try again.'
          : 'Reference not found. Check it against your SMS (example: K7QX2MAB-25).'
      } finally {
        this.loading = false
      }
    }
  }
}
</script>

<style scoped>
.wrap { max-width: 640px; margin: 24px auto; padding: 16px; }
</style>
