<template>
  <el-dialog title="Complete the draw" :visible.sync="visible" width="620px">
    <el-form label-width="220px" @submit.native.prevent="check">
      <el-form-item v-for="(prize, i) in lottery.prizes" :key="prize.id" :label="`Rank ${prize.rank}: ${prize.description}`">
        <el-input v-model="numbers[i]" inputmode="numeric" placeholder="Winning ticket number" @input="preview = null" />
      </el-form-item>
    </el-form>

    <template v-if="preview">
      <el-alert v-for="e in preview.errors" :key="e" :title="e" type="error" :closable="false" style="margin-bottom:6px" />
      <el-table :data="preview.rows" size="small">
        <el-table-column prop="rank" label="Rank" width="60" />
        <el-table-column prop="number" label="Ticket" width="70" />
        <el-table-column prop="buyer_name" label="Name" />
        <el-table-column prop="buyer_phone" label="Phone" />
        <el-table-column prop="status" label="Status" width="90" />
      </el-table>
      <template v-if="!preview.errors.length">
        <el-alert v-if="preview.unpaid_bookings" :title="`${preview.unpaid_bookings} booking(s) are still unpaid and will be locked as unpaid.`" type="warning" :closable="false" />
        <p><b>This cannot be undone.</b> Type the round number ({{ lottery.round_no }}) to confirm.</p>
        <el-input v-model="confirmRound" style="width:160px" />
      </template>
    </template>

    <span slot="footer">
      <el-button @click="visible = false">Cancel</el-button>
      <el-button :disabled="!filled" :loading="busy" @click="check">Check winners</el-button>
      <el-button type="danger" :disabled="!ready" :loading="busy" @click="complete">Complete and post</el-button>
    </span>
  </el-dialog>
</template>

<script>
import { previewDraw, completeDraw } from '@/api/iqub'

export default {
  name: 'DrawDialog',
  props: { lottery: { type: Object, required: true }},
  data() {
    return { visible: false, busy: false, numbers: [], preview: null, confirmRound: '' }
  },
  computed: {
    filled() { return this.lottery.prizes.every((p, i) => /^\d+$/.test(this.numbers[i] || '')) },
    ready() {
      return this.preview && !this.preview.errors.length && Number(this.confirmRound) === this.lottery.round_no
    }
  },
  methods: {
    open() {
      this.numbers = this.lottery.prizes.map(() => '')
      this.preview = null
      this.confirmRound = ''
      this.visible = true
    },
    async check() {
      if (!this.filled) return
      this.busy = true
      try {
        this.preview = await previewDraw(this.lottery.id, this.numbers.map(Number))
      } finally {
        this.busy = false
      }
    },
    async complete() {
      this.busy = true
      try {
        await completeDraw(this.lottery.id, { winners: this.numbers.map(Number), confirm_round: Number(this.confirmRound) })
        this.visible = false
        this.$message.success('Draw completed. Winners are posted and will get an SMS.')
        this.$emit('completed')
      } finally {
        this.busy = false
      }
    }
  }
}
</script>
