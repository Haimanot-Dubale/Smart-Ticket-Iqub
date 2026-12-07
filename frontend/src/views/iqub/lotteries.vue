<template>
  <div v-loading="loading" class="app-container">
    <el-button type="primary" icon="el-icon-plus" style="margin-bottom:16px" @click="$refs.form.open()">New lottery</el-button>
    <p v-if="!loading && !items.length">No active lottery yet.</p>
    <el-row :gutter="16">
      <el-col v-for="l in items" :key="l.id" :xs="24" :sm="12" :lg="8">
        <el-card shadow="hover" style="margin-bottom:16px">
          <div slot="header">
            <b>{{ l.name }}</b> <el-tag size="mini">Round {{ l.round_no }}</el-tag>
            <div v-if="isAdmin" style="color:#909399">Agent: {{ l.agent.name }}</div>
          </div>
          <el-progress :percentage="Math.floor(l.paid_count * 100 / l.ticket_count)" />
          <p>{{ l.paid_count }} paid, {{ l.reserved_count }} unpaid, {{ l.ticket_count - l.paid_count - l.reserved_count }} available</p>
          <p>Price {{ money(l.ticket_price) }}. Collected {{ money(l.paid_count * l.ticket_price) }}</p>
          <p>Draw date: {{ l.draw_date || 'not set' }}</p>
          <p v-if="l.overdue_count"><el-tag type="warning">{{ l.overdue_count }} overdue unpaid</el-tag></p>
          <el-button type="primary" size="small" @click="$router.push(`/lottery/${l.id}`)">Open tickets</el-button>
          <el-button size="small" @click="$refs.form.open(l)">Edit</el-button>
          <el-button v-if="!l.paid_count && !l.reserved_count" size="small" type="danger" plain @click="remove(l)">Delete</el-button>
        </el-card>
      </el-col>
    </el-row>
    <lottery-form ref="form" @saved="load" />
  </div>
</template>

<script>
import { lotteries, deleteLottery, money } from '@/api/iqub'
import LotteryForm from './components/LotteryForm'

export default {
  name: 'Active',
  components: { LotteryForm },
  data() {
    return { items: [], loading: true }
  },
  computed: {
    isAdmin() { return this.$store.getters.user.role !== 'agent' }
  },
  created() { this.load() },
  methods: {
    money,
    async load() {
      this.loading = true
      try {
        this.items = await lotteries('active')
      } finally {
        this.loading = false
      }
    },
    async remove(l) {
      const ok = await this.$confirm(`Delete ${l.name} Round ${l.round_no}?`, 'Delete lottery', { type: 'warning' }).catch(() => false)
      if (!ok) return
      await deleteLottery(l.id)
      this.load()
    }
  }
}
</script>
