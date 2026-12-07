<template>
  <div v-loading="!stats" class="app-container">
    <template v-if="stats">
      <el-row :gutter="16">
        <el-col v-for="card in cards" :key="card.label" :xs="12" :sm="8" :lg="4">
          <el-card shadow="never" style="margin-bottom:16px">
            <div style="color:#909399">{{ card.label }}</div>
            <h3>{{ card.value }}</h3>
          </el-card>
        </el-col>
      </el-row>
      <h3>Needs your attention</h3>
      <p v-if="!stats.alerts.length">Nothing to fix right now.</p>
      <div v-for="(alert, i) in stats.alerts" :key="i" style="margin-bottom:8px;cursor:pointer" @click="open(alert)">
        <el-alert :title="alert.text" :type="alert.type" :closable="false" show-icon />
      </div>
    </template>
  </div>
</template>

<script>
import { dashboard, money } from '@/api/iqub'

export default {
  name: 'Dashboard',
  data() {
    return { stats: null }
  },
  computed: {
    cards() {
      const s = this.stats
      return [
        { label: 'Active lotteries', value: s.active_lotteries },
        { label: 'Paid tickets', value: s.paid_tickets },
        { label: 'Unpaid bookings', value: s.unpaid_tickets },
        { label: 'Collected', value: money(s.collected) },
        { label: 'Still to collect', value: money(s.outstanding) }
      ]
    }
  },
  async created() {
    this.stats = await dashboard()
  },
  methods: {
    open(alert) {
      this.$router.push(alert.lottery_id ? `/lottery/${alert.lottery_id}` : '/sms')
    }
  }
}
</script>
