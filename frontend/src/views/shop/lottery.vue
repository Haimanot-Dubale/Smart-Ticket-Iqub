<template>
  <shop-shell :title="agentName" :code="code" :lang-label="t('lang')" @lang="toggleLang" @home="$router.push('/a/' + code)">
    <el-alert v-if="missing" :title="t('notAvailable')" type="error" :closable="false" show-icon />
    <template v-if="info">
      <h3 style="margin:4px 0">{{ info.lottery.name }} <small class="muted">{{ t('round') }} {{ info.lottery.round_no }}</small></h3>
      <div class="muted">{{ t('price') }}: {{ money(info.lottery.price) }} <span v-if="info.lottery.draw_date">· {{ t('drawDate') }}: {{ info.lottery.draw_date }}</span></div>
      <ul class="prizes"><li v-for="p in info.lottery.prizes" :key="p.rank">{{ t('rank') }} {{ p.rank }}: {{ p.description }}</li></ul>

      <el-alert v-if="info.lottery.status !== 'active'" :title="t('expired')" type="info" :closable="false" show-icon />
      <el-alert v-else-if="!info.accepting" :title="t('notAccepting')" type="warning" :closable="false" show-icon />

      <div v-if="info.map" class="legend">
        <span><i class="dot a" /> {{ t('available') }}</span>
        <span><i class="dot r" /> {{ t('waiting') }}</span>
        <span><i class="dot p" /> {{ t('paid') }}</span>
      </div>
      <p v-if="info.map" class="muted">{{ t('pickHelp') }} ({{ t('max', { n: info.max_tickets }) }})</p>

      <div v-if="info.map" class="grid">
        <button
          v-for="n in numbers"
          :key="n"
          type="button"
          :class="['t', cls(n), { sel: selected.indexOf(n) >= 0 }]"
          :disabled="cls(n) !== 'a' || !info.accepting"
          @click="toggle(n)"
        >{{ n }}</button>
      </div>

      <div v-if="selected.length" class="bar">
        <div>
          <b>{{ t('selected') }}:</b> {{ selected.join(', ') }}<br>
          <b>{{ t('total') }}:</b> {{ money(total) }}
        </div>
        <div>
          <el-button size="small" @click="selected = []">{{ t('clear') }}</el-button>
          <el-button type="success" @click="dialog = true">{{ t('continue') }}</el-button>
        </div>
      </div>
    </template>

    <el-dialog :title="t('book')" :visible.sync="dialog" width="92%" style="max-width:460px;margin:0 auto" append-to-body>
      <p>{{ t('selected') }}: <b>{{ selected.join(', ') }}</b> · {{ money(total) }}</p>
      <el-form label-position="top" @submit.native.prevent="submit">
        <el-form-item :label="t('yourName')"><el-input v-model="form.name" maxlength="100" /></el-form-item>
        <el-form-item :label="t('yourPhone')">
          <el-input v-model="form.phone" inputmode="numeric" maxlength="14"><template slot="prepend">+251</template></el-input>
          <div class="muted">{{ t('phoneHint') }}</div>
        </el-form-item>
        <input v-model="form.website" class="hp" type="text" tabindex="-1" autocomplete="off" aria-hidden="true">
      </el-form>
      <span slot="footer">
        <el-button type="success" :loading="busy" style="width:100%" @click="submit">{{ t('book') }}</el-button>
      </span>
    </el-dialog>
  </shop-shell>
</template>

<script>
import ShopShell from './components/ShopShell'
import i18n, { remember } from './i18n'
import { shopLottery, shopBook, shopHome, money } from '@/api/iqub'

export default {
  name: 'ShopLottery',
  components: { ShopShell },
  mixins: [i18n],
  data() {
    return { info: null, agentName: '', missing: false, selected: [], dialog: false, busy: false, timer: null, form: { name: '', phone: '', website: '' }}
  },
  computed: {
    code() { return this.$route.params.code.toUpperCase() },
    lcode() { return this.$route.params.lcode.toUpperCase() },
    numbers() { return this.info && this.info.lottery ? Array.from({ length: this.info.lottery.ticket_count }, (_, i) => i + 1) : [] },
    total() { return this.selected.length * Number(this.info.lottery.price) }
  },
  async created() {
    const saved = remember.get('iqub_customer', {})
    this.form.name = saved.name || ''
    this.form.phone = saved.phone || ''
    try {
      const [info, home] = await Promise.all([shopLottery(this.code, this.lcode), shopHome(this.code)])
      this.info = info
      this.agentName = home.agent.name
    } catch (e) {
      this.missing = true
      return
    }
    this.timer = setInterval(this.refresh, 20000)
  },
  beforeDestroy() { clearInterval(this.timer) },
  methods: {
    money,
    cls(n) { return (this.info.map.charAt(n - 1) || 'A').toLowerCase() },
    toggle(n) {
      const i = this.selected.indexOf(n)
      if (i >= 0) return this.selected.splice(i, 1)
      if (this.selected.length >= this.info.max_tickets) return this.$message.warning(this.t('max', { n: this.info.max_tickets }))
      this.selected.push(n)
      this.selected.sort((a, b) => a - b)
    },
    async refresh() {
      try {
        this.info = await shopLottery(this.code, this.lcode)
        this.selected = this.selected.filter(n => this.cls(n) === 'a')
      } catch (e) { /* keep the old view */ }
    },
    localPhone() {
      const digits = this.form.phone.replace(/[\s\-()]/g, '').replace(/^(\+251|251|0)(?=[79]\d{8}$)/, '')
      return /^[79]\d{8}$/.test(digits) ? digits : null
    },
    async submit() {
      if (this.form.name.trim().length < 2) return this.$message.error(this.t('badName'))
      const phone = this.localPhone()
      if (!phone) return this.$message.error(this.t('badPhone'))
      this.busy = true
      try {
        const booking = await shopBook(this.code, this.lcode, { name: this.form.name.trim(), phone, tickets: this.selected, website: this.form.website })
        remember.set('iqub_customer', { name: this.form.name.trim(), phone })
        const key = 'iqub_bookings_' + this.code
        remember.set(key, [booking.reference].concat(remember.get(key, []).filter(r => r !== booking.reference)).slice(0, 10))
        this.$router.push('/a/' + this.code + '/booking/' + booking.reference)
      } catch (e) {
        const status = e.response && e.response.status
        this.$message.error((e.response && e.response.data && e.response.data.message) || e.message)
        if (status === 409) {
          this.dialog = false
          this.$message.warning(this.t('taken'))
          await this.refresh()
        }
      } finally {
        this.busy = false
      }
    }
  }
}
</script>

<style scoped>
.muted { color: #777; font-size: 13px; }
.prizes { margin: 6px 0; padding-left: 18px; font-size: 14px; }
.legend { display: flex; flex-wrap: wrap; gap: 12px; font-size: 13px; margin: 8px 0 2px; }
.dot { display: inline-block; width: 12px; height: 12px; border-radius: 3px; vertical-align: -1px; }
.dot.a, .t.a { background: #2e8b3d; }
.dot.r, .t.r { background: #f5c518; color: #222; }
.dot.p, .t.p { background: #d32f2f; }
.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(54px, 1fr)); gap: 6px; }
.t { border: 2px solid transparent; border-radius: 8px; color: #fff; font-weight: 700; font-size: 15px; padding: 12px 0; }
.t.a { cursor: pointer; }
.t:disabled { opacity: .85; cursor: not-allowed; }
.t.r:disabled, .t.p:disabled { cursor: not-allowed; }
.t.sel { border-color: #0d47a1; box-shadow: 0 0 0 3px #90caf9; transform: scale(1.05); }
.bar { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; padding: 10px 14px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 -2px 8px rgba(0,0,0,.15); z-index: 20; font-size: 14px; }
.hp { position: absolute; left: -9999px; width: 1px; height: 1px; opacity: 0; }
</style>
