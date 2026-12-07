<template>
  <div style="max-width:700px;margin:40px auto;padding:16px">
    <template v-if="result">
      <h2>{{ result.name }}, Round {{ result.round_no }}</h2>
      <p>Drawn {{ dateTime(result.drawn_at) }}</p>
      <el-table :data="result.winners" border>
        <el-table-column prop="rank" label="Rank" width="60" />
        <el-table-column prop="number" label="Ticket" width="80" />
        <el-table-column prop="prize" label="Prize" />
        <el-table-column prop="name" label="Winner" />
        <el-table-column prop="phone" label="Phone" />
      </el-table>
    </template>
  </div>
</template>

<script>
import { publicResults, dateTime } from '@/api/iqub'

export default {
  name: 'Results',
  data() {
    return { result: null }
  },
  async created() {
    this.result = await publicResults(this.$route.params.code)
  },
  methods: { dateTime }
}
</script>
