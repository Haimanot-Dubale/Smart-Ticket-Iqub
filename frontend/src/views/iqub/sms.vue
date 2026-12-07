<template>
  <div class="app-container">
    <el-radio-group v-model="status" style="margin-bottom:12px" @change="load(1)">
      <el-radio-button label="">All</el-radio-button>
      <el-radio-button label="queued">Queued</el-radio-button>
      <el-radio-button label="sent">Sent</el-radio-button>
      <el-radio-button label="failed">Failed</el-radio-button>
    </el-radio-group>
    <el-table v-loading="loading" :data="page.data" border>
      <el-table-column label="Time" width="170"><template slot-scope="{ row }">{{ dateTime(row.created_at) }}</template></el-table-column>
      <el-table-column prop="phone" label="Phone" width="140" />
      <el-table-column prop="body" label="Message" />
      <el-table-column prop="provider" label="Provider" width="130" />
      <el-table-column label="Status" width="240">
        <template slot-scope="{ row }">
          <el-tooltip :disabled="!row.error" :content="row.error || ''">
            <el-tag :type="{ sent: 'success', failed: 'danger', queued: 'info' }[row.status]">{{ row.status }}</el-tag>
            <div v-if="row.error" style="font-size:11px;color:#c00;margin-top:4px">{{ row.error }}</div>
          </el-tooltip>
        </template>
      </el-table-column>
      <el-table-column width="90">
        <template slot-scope="{ row }">
          <el-button v-if="row.status === 'failed'" size="mini" @click="retry(row)">Retry</el-button>
        </template>
      </el-table-column>
    </el-table>
    <el-pagination layout="prev, pager, next" :total="page.total" :page-size="30" :current-page="page.current_page" @current-change="load" />
  </div>
</template>

<script>
import { smsLog, retrySms, dateTime } from '@/api/iqub'

export default {
  name: 'Sms',
  data() {
    return { status: '', loading: false, page: { data: [], total: 0, current_page: 1 }}
  },
  created() { this.load(1) },
  methods: {
    dateTime,
    async load(number) {
      this.loading = true
      try {
        this.page = await smsLog({ page: number, status: this.status || undefined })
      } finally {
        this.loading = false
      }
    },
    async retry(row) {
      await retrySms(row.id)
      this.load(this.page.current_page)
    }
  }
}
</script>
