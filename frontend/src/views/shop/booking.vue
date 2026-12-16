<template>
  <shop-shell :title="b ? b.agent.name : ''" :code="code" :lang-label="t('lang')" @lang="toggleLang" @home="$router.push('/a/' + code)">
    <el-alert v-if="missing" :title="t('notAvailable')" type="error" :closable="false" show-icon />
    <template v-if="b">
      <el-steps :active="step" finish-status="success" align-center style="margin:6px 0 14px">
        <el-step :title="t('step1')" />
        <el-step :title="t('step2')" />
        <el-step :title="t('step3')" />
      </el-steps>

      <div class="card stub" :class="b.status">
        <div class="stub-top">{{ b.agent.name }}</div>
        <div class="muted">{{ t('bookingRef') }} — {{ t('saveRef') }}</div>
        <div class="ref">{{ b.reference }}</div>
        <div>{{ b.lottery.name }} · {{ t('round') }} {{ b.lottery.round_no }}</div>
        <div>{{ t('ticket') }}: <el-tag v-for="n in b.tickets" :key="n" size="small" style="margin-right:4px">#{{ n }}</el-tag></div>
        <div>{{ t('amount') }}: <b class="amt">{{ money(b.amount) }}</b></div>
      </div>

      <template v-if="b.status === 'pending'">
        <el-alert v-if="b.paid_claimed" :title="t('claimed')" type="warning" :closable="false" show-icon />
        <div v-else class="timer">⏱ {{ t('timeLeft') }}: <b>{{ left }}</b></div>

        <div class="card">
          <h4 style="margin:0 0 8px">{{ t('payTitle') }}</h4>
          <div v-if="b.payment.telebirr" class="pay">
            <div>{{ t('telebirr') }}</div>
            <div class="num">{{ b.payment.telebirr }} <el-button size="mini" @click="copy(b.payment.telebirr)">{{ t('copy') }}</el-button></div>
            <div v-if="b.payment.account_holder" class="muted">{{ t('holder') }}: {{ b.payment.account_holder }}</div>
          </div>
          <div v-if="b.payment.cbe" class="pay">
            <div>{{ t('cbe') }}</div>
            <div class="num">{{ b.payment.cbe }} <el-button size="mini" @click="copy(b.payment.cbe)">{{ t('copy') }}</el-button></div>
            <div v-if="b.payment.account_holder" class="muted">{{ t('holder') }}: {{ b.payment.account_holder }}</div>
          </div>
          <div v-if="b.payment.other_bank_account" class="pay">
            <div>{{ t('other') }}: {{ b.payment.other_bank_name }}</div>
            <div class="num">{{ b.payment.other_bank_account }} <el-button size="mini" @click="copy(b.payment.other_bank_account)">{{ t('copy') }}</el-button></div>
          </div>
          <p class="muted">{{ t('payExact') }}</p>
        </div>

        <div v-if="!b.paid_claimed" class="card">
          <el-form label-position="top">
            <el-form-item :label="t('method')">
              <el-radio-group v-model="method">
                <el-radio v-if="b.payment.telebirr" label="telebirr">Telebirr</el-radio>
                <el-radio v-if="b.payment.cbe" label="cbe">CBE</el-radio>
                <el-radio v-if="b.payment.other_bank_account" label="other">{{ b.payment.other_bank_name || 'Bank' }}</el-radio>
              </el-radio-group>
            </el-form-item>
            <el-form-item :label="t('txn')"><el-input v-model="txn" maxlength="60" /></el-form-item>
          </el-form>
          <el-button type="success" style="width:100%" :loading="busy" :disabled="!method" @click="paid">✔ {{ t('iPaid') }}</el-button>
        </div>
        <el-button type="text" @click="cancel">{{ t('cancel') }}</el-button>
      </template>

      <template v-else>
        <el-alert :title="t(b.status)" :type="b.status === 'confirmed' ? 'success' : 'error'" :closable="false" show-icon />
        <p v-if="b.note">{{ t('reason') }}: {{ b.note }}</p>
        <div v-if="b.status === 'confirmed'" class="card">
          <div v-for="n in b.tickets" :key="n"><router-link :to="'/check/' + b.lottery.code + '-' + n">{{ t('checkTicket') }} #{{ n }}</router-link></div>
        </div>
        <el-button type="primary" style="width:100%" @click="$router.push('/a/' + code)">{{ b.status === 'confirmed' ? t('moreTickets') : t('back') }}</el-button>
      </template>

      <p v-if="b.agent.phone" class="center"><a :href="'tel:' + b.agent.phone">📞 {{ t('call') }}: {{ b.agent.phone }}</a></p>
    </template>
  </shop-shell>
</template>

<script>
import ShopShell from './components/ShopShell'
import i18n from './i18n'
import { shopBooking, shopPaid, shopCancel, money } from '@/api/iqub'

export default {
  name: 'ShopBooking',
  components: { ShopShell },
  mixins: [i18n],
  data() {
    return { b: null, missing: false, method: '', txn: '', busy: false, offset: 0, now: Date.now(), poll: null, tick: null }
  },
  computed: {
    code() { return this.$route.params.code.toUpperCase() },
    ref() { return this.$route.params.ref.toUpperCase() },
    step() {
      if (!this.b) return 0
      if (this.b.status === 'confirmed') return 3
      return this.b.paid_claimed ? 2 : 1
    },
    left() {
      const ms = new Date(this.b.expires_at).getTime() - (this.now + this.offset)
      if (ms <= 0) return '00:00'
      const s = Math.floor(ms / 1000)
      const h = Math.floor(s / 3600)
      const mm = String(Math.floor((s % 3600) / 60)).padStart(2, '0')
      const ss = String(s % 60).padStart(2, '0')
      return h ? `${h}:${mm}:${ss}` : `${mm}:${ss}`
    }
  },
  async created() {
    await this.load()
    this.tick = setInterval(() => { this.now = Date.now() }, 1000)
    this.poll = setInterval(() => { if (this.b && this.b.status === 'pending') this.load() }, 10000)
  },
  beforeDestroy() {
    clearInterval(this.tick)
    clearInterval(this.poll)
  },
  methods: {
    money,
    apply(b) {
      this.b = b
      this.offset = new Date(b.server_time).getTime() - Date.now()
      if (!this.method && b.payment) {
        this.method = b.payment.telebirr ? 'telebirr' : (b.payment.cbe ? 'cbe' : 'other')
      }
    },
    async load() {
      try { this.apply(await shopBooking(this.code, this.ref)) } catch (e) { if (!this.b) this.missing = true }
    },
    copy(text) {
      const done = () => this.$message.success(this.t('copied'))
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(done, () => {})
      else done()
    },
    async paid() {
      this.busy = true
      try {
        this.apply(await shopPaid(this.code, this.ref, { method: this.method, reference: this.txn }))
      } catch (e) {
        this.$message.error((e.response && e.response.data && e.response.data.message) || e.message)
      } finally { this.busy = false }
    },
    async cancel() {
      const ok = await this.$confirm(this.t('cancelAsk'), this.t('cancel')).catch(() => false)
      if (!ok) return
      try { this.apply(await shopCancel(this.code, this.ref)) } catch (e) {
        this.$message.error((e.response && e.response.data && e.response.data.message) || e.message)
      }
    }
  }
}
</script>

<style scoped>
.card { background: #fff; border-radius: 16px; padding: 16px; margin: 12px 0; box-shadow: 0 2px 10px rgba(16, 40, 30, .08); }
.stub { border-top: 8px solid #f5c518; position: relative; }
.stub.confirmed { border-top-color: #2e8b3d; }
.stub.rejected, .stub.expired, .stub.cancelled { border-top-color: #d32f2f; }
.stub-top { font-size: 12px; text-transform: uppercase; letter-spacing: 1.5px; color: #6d7a74; margin-bottom: 4px; }
.muted { color: #777; font-size: 13px; }
.ref { font-size: 28px; font-weight: 800; letter-spacing: 3px; color: #1b5e20; }
.amt { font-size: 20px; color: #d32f2f; }
.timer { text-align: center; font-size: 18px; margin: 8px 0; }
.pay { border-top: 1px dashed #ddd; padding: 8px 0; }
.pay:first-of-type { border-top: 0; }
.num { font-size: 22px; font-weight: 700; letter-spacing: 1px; }
.center { text-align: center; margin-top: 20px; }
</style>
