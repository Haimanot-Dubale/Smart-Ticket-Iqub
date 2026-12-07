<template>
  <div class="app-container">
    <el-table v-loading="loading" :data="items" border>
      <el-table-column type="expand">
        <template slot-scope="{ row }">
          <p v-for="w in row.winners" :key="w.id">
            Rank {{ w.rank }}: ticket #{{ w.ticket.number }}, {{ w.ticket.buyer_name }} ({{ w.ticket.buyer_phone }})
          </p>
        </template>
      </el-table-column>
      <el-table-column prop="name" label="Lottery" />
      <el-table-column prop="round_no" label="Round" width="80" />
      <el-table-column prop="agent.name" label="Agent" />
      <el-table-column label="Drawn at"><template slot-scope="{ row }">{{ dateTime(row.drawn_at) }}</template></el-table-column>
      <el-table-column label="Collected"><template slot-scope="{ row }">{{ money(row.paid_count * row.ticket_price) }}</template></el-table-column>
      <el-table-column label="Actions" width="280">
        <template slot-scope="{ row }">
          <el-button size="mini" @click="$router.push(`/lottery/${row.id}`)">Tickets</el-button>
          <el-button size="mini" @click="exportCsv(row.id, row.public_code)">CSV</el-button>
          <el-button size="mini" type="primary" @click="share(row)">Public results</el-button>
        </template>
      </el-table-column>
    </el-table>
  </div>
</template>

<script>
import { lotteries, exportCsv, money, dateTime } from '@/api/iqub'

export default {
  name: 'History',
  data() {
    return { items: [], loading: true }
  },
  async created() {
    try {
      this.items = await lotteries('drawn')
    } finally {
      this.loading = false
    }
  },
  methods: {
    money,
    dateTime,
    exportCsv,
    share(row) {
      window.open(this.$router.resolve(`/results/${row.public_code}`).href, '_blank')
    }
  }
}
</script>
