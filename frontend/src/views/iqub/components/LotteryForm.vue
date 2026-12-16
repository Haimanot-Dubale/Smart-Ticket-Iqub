<template>
  <el-dialog :title="form.id ? 'Edit lottery' : 'New lottery'" :visible.sync="visible" width="560px" append-to-body>
    <el-form label-position="top" size="small">
      <el-form-item v-if="isAdmin && !form.id" label="Agent">
        <el-select v-model="form.agent_id" filterable style="width:100%" @change="suggestRound">
          <el-option v-for="a in agents" :key="a.id" :label="`${a.name} (${a.username})`" :value="a.id" />
        </el-select>
      </el-form-item>
      <el-form-item label="Logo (shown to customers on your page)">
        <logo-upload v-model="form.logo" :current="currentLogo" />
      </el-form-item>
      <el-form-item label="Lottery name"><el-input v-model="form.name" maxlength="100" @blur="suggestRound" /></el-form-item>
      <el-form-item label="Round number"><el-input-number v-model="form.round_no" :min="1" :precision="0" /></el-form-item>
      <el-form-item label="Number of tickets (up to 100,000)">
        <el-input-number v-model="form.ticket_count" :min="1" :max="100000" :precision="0" />
        <div v-if="form.ticket_count > 20000" style="color:#e6a23c;font-size:12px">Very large lottery: creating it takes a few seconds.</div>
      </el-form-item>
      <el-form-item label="Ticket price (ETB)"><el-input-number v-model="form.ticket_price" :min="1" :precision="2" /></el-form-item>
      <el-form-item label="Flag unpaid bookings after (hours)"><el-input-number v-model="form.hold_hours" :min="1" :max="720" :precision="0" /></el-form-item>
      <el-form-item label="Draw date (optional)">
        <el-date-picker
          v-model="form.draw_date"
          type="date"
          format="dd/MM/yyyy"
          value-format="yyyy-MM-dd"
          placeholder="Pick a date"
          :editable="false"
          :picker-options="{ disabledDate: d => d.getFullYear() < 2026 || d.getFullYear() > 2035 }"
        />
      </el-form-item>
      <el-form-item label="Prizes, first prize at the top">
        <div v-for="(p, i) in form.prizes" :key="i" style="display:flex;gap:8px;margin-bottom:8px">
          <b>{{ i + 1 }}</b>
          <el-input v-model="p.description" placeholder="Prize, e.g. 50,000 ETB or Bajaj" />
          <el-input v-model="p.amount" type="number" min="0" placeholder="Value ETB" style="width:140px" />
          <el-button :disabled="form.prizes.length === 1" icon="el-icon-delete" @click="form.prizes.splice(i, 1)" />
        </div>
        <el-button v-if="form.prizes.length < 5" type="text" @click="form.prizes.push({ description: '', amount: '' })">+ Add prize</el-button>
      </el-form-item>
    </el-form>
    <el-alert
      :type="prizeTotal > revenue ? 'error' : 'info'"
      :closable="false"
      :title="`If sold out: ${money(revenue)}. Prize value: ${money(prizeTotal)}.${prizeTotal > revenue ? ' Prizes are higher than sales!' : ''}`"
    />
    <span slot="footer">
      <el-button @click="visible = false">Cancel</el-button>
      <el-button type="primary" :loading="saving" :disabled="!valid" @click="save">Save</el-button>
    </span>
  </el-dialog>
</template>

<script>
import LogoUpload from './LogoUpload'
import { createLottery, updateLottery, nextRound, users, money } from '@/api/iqub'

const blank = () => ({
  id: null, agent_id: null, name: '', round_no: 1, ticket_count: 100, ticket_price: 100,
  hold_hours: 24, draw_date: null, prizes: [{ description: '', amount: '' }]
})

export default {
  name: 'LotteryForm',
  components: { LogoUpload },
  data() {
    return { visible: false, saving: false, form: blank(), agents: [] }
  },
  computed: {
    currentLogo() {
      return this.form.id && this.form.has_logo ? `/api/public/logo/${this.form.public_code}?v=${Date.now()}` : ''
    },
    isAdmin() { return this.$store.getters.user.role !== 'agent' },
    revenue() { return this.form.ticket_count * this.form.ticket_price },
    prizeTotal() { return this.form.prizes.reduce((sum, p) => sum + Number(p.amount || 0), 0) },
    valid() {
      const f = this.form
      return f.name.trim() && f.prizes.every(p => p.description.trim()) && (!this.isAdmin || f.id || f.agent_id)
    }
  },
  methods: {
    money,
    async open(lottery) {
      this.form = lottery ? {
        ...blank(),
        ...JSON.parse(JSON.stringify(lottery)),
        ticket_price: Number(lottery.ticket_price),
        prizes: lottery.prizes.map(p => ({ description: p.description, amount: p.amount }))
      } : blank()
      this.visible = true
      if (this.isAdmin && !lottery) this.agents = (await users()).filter(u => u.role === 'agent' && u.is_active)
    },
    async suggestRound() {
      const { id, name, agent_id } = this.form
      if (id || !name.trim() || (this.isAdmin && !agent_id)) return
      this.form.round_no = (await nextRound({ name, agent_id })).round_no
    },
    async save() {
      this.saving = true
      try {
        const data = { ...this.form, prizes: this.form.prizes.map(p => ({ ...p, amount: p.amount === '' ? null : p.amount })) }
        await (data.id ? updateLottery(data.id, data) : createLottery(data))
        this.visible = false
        this.$emit('saved')
      } finally {
        this.saving = false
      }
    }
  }
}
</script>
