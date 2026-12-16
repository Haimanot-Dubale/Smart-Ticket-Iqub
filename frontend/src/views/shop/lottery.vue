<template>
  <shop-shell :title="agentName" :logo="agentLogo" :code="code" :lang-label="t('lang')" @lang="toggleLang" @home="$router.push('/a/' + code)">
    <template slot="hero">
      <section v-if="info" class="lhero">
        <div class="lhero-in">
          <img v-if="info.lottery.logo_url" :src="info.lottery.logo_url" class="llogo" alt="">
          <div v-else class="llogo ph">🎟</div>
          <div class="ltext">
            <h1>{{ info.lottery.name }}</h1>
            <div class="lmeta">
              <span class="pill">{{ t('round') }} {{ info.lottery.round_no }}</span>
              <span class="pill gold">{{ money(info.lottery.price) }}</span>
              <span v-if="info.lottery.draw_date" class="pill">📅 {{ info.lottery.draw_date }}</span>
            </div>
          </div>
        </div>
        <div v-if="info.lottery.prizes.length" class="prizes">
          <span v-for="p in info.lottery.prizes" :key="p.rank">{{ medal(p.rank) }} {{ p.description }}</span>
        </div>
      </section>
    </template>

    <el-alert v-if="missing" :title="t('notAvailable')" type="error" :closable="false" show-icon style="margin-top:14px" />

    <template v-if="info">
      <el-alert v-if="info.lottery.status !== 'active'" :title="t('expired')" type="info" :closable="false" show-icon style="margin-top:14px" />
      <el-alert v-else-if="!info.accepting" :title="t('notAccepting')" type="warning" :closable="false" show-icon style="margin-top:14px" />

      <template v-if="info.map">
        <div class="tiles">
          <div class="tile a"><b>{{ counts.a }}</b><span>{{ t('freeShort') }}</span></div>
          <div class="tile r"><b>{{ counts.r }}</b><span>{{ t('bookedShort') }}</span></div>
          <div class="tile p"><b>{{ counts.p }}</b><span>{{ t('paidShort') }}</span></div>
        </div>
        <div class="sx-meter" style="margin-top:10px">
          <i class="p" :style="{ width: pct(counts.p) + '%' }" />
          <i class="r" :style="{ width: pct(counts.r) + '%' }" />
          <i class="a" :style="{ width: pct(counts.a) + '%' }" />
        </div>

        <div class="tools">
          <el-input v-model="jump" size="small" inputmode="numeric" :placeholder="t('jump')" class="jump" @keyup.enter.native="goTo">
            <el-button slot="append" icon="el-icon-search" @click="goTo" />
          </el-input>
          <button type="button" class="chip" :disabled="!counts.a || !info.accepting" @click="lucky">{{ t('lucky') }}</button>
          <label class="chip"><input v-model="onlyFree" type="checkbox"> {{ t('onlyFree') }}</label>
        </div>
        <p class="sx-muted" style="margin:6px 0 10px">{{ t('pickHelp') }} ({{ t('max', { n: info.max_tickets }) }})</p>

        <div class="legend">
          <span><i class="sx-dot a" />{{ t('available') }}</span>
          <span><i class="sx-dot r" />{{ t('waiting') }}</span>
          <span><i class="sx-dot p" />{{ t('paid') }}</span>
        </div>

        <p v-if="onlyFree && !counts.a" class="sx-muted">{{ t('noFree') }}</p>
        <el-pagination
          v-if="matching.length > pageSize"
          small
          layout="prev, pager, next"
          :pager-count="5"
          :page-size="pageSize"
          :total="matching.length"
          :current-page.sync="page"
          class="pages"
        />
        <div class="grid">
          <button
            v-for="n in shownNumbers"
            :id="'t' + n"
            :key="n"
            type="button"
            :class="['t', cls(n), { sel: selected.indexOf(n) >= 0 }]"
            :disabled="cls(n) !== 'a' || !info.accepting"
            @click="toggle(n)"
          >{{ n }}</button>
        </div>
        <el-pagination
          v-if="matching.length > pageSize"
          small
          layout="prev, pager, next"
          :pager-count="5"
          :page-size="pageSize"
          :total="matching.length"
          :current-page.sync="page"
          class="pages"
        />
      </template>
    </template>

    <div v-if="selected.length" class="bar">
      <div class="bar-in">
        <div>
          <div class="sel-list">🎟 {{ selected.join(', ') }}</div>
          <div class="sel-total">{{ t('total') }}: <b>{{ money(total) }}</b></div>
        </div>
        <div class="bar-btns">
          <button type="button" class="ghost" @click="selected = []">{{ t('clear') }}</button>
          <button type="button" class="go" @click="dialog = true">{{ t('continue') }} →</button>
        </div>
      </div>
    </div>

    <el-dialog :title="t('book')" :visible.sync="dialog" width="92%" style="max-width:460px;margin:0 auto" append-to-body>
      <p>{{ t('selected') }}: <b>{{ selected.join(', ') }}</b> · {{ money(total) }}</p>
      <el-form label-position="top" @submit.native.prevent="submit">
        <el-form-item :label="t('yourName')"><el-input v-model="form.name" maxlength="100" /></el-form-item>
        <el-form-item :label="t('yourPhone')">
          <el-input v-model="form.phone" inputmode="numeric" maxlength="14"><template slot="prepend">+251</template></el-input>
          <div class="sx-muted">{{ t('phoneHint') }}</div>
        </el-form-item>
        <input v-model="form.website" class="hp" type="text" tabindex="-1" autocomplete="off" aria-hidden="true">
      </el-form>
      <span slot="footer">
        <button type="button" class="sx-big" :disabled="busy" @click="submit">{{ busy ? '…' : t('book') }}</button>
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
    return {
      info: null, agentName: '', agentLogo: '', missing: false, selected: [], dialog: false, busy: false, timer: null,
      jump: '', onlyFree: false, page: 1, pageSize: 400, form: { name: '', phone: '', website: '' }
    }
  },
  computed: {
    code() { return this.$route.params.code.toUpperCase() },
    lcode() { return this.$route.params.lcode.toUpperCase() },
    // ticket numbers to show: all of them, or only the available ones; shown one page at a time (a lottery can have 100,000)
    matching() {
      if (!this.info || !this.info.map) return []
      const out = []
      const map = this.info.map
      for (let i = 0; i < map.length; i++) if (!this.onlyFree || map.charAt(i) === 'A') out.push(i + 1)
      return out
    },
    shownNumbers() { return this.matching.slice((this.page - 1) * this.pageSize, this.page * this.pageSize) },
    counts() {
      const out = { a: 0, r: 0, p: 0 }
      if (this.info && this.info.map) for (const ch of this.info.map) out[ch.toLowerCase()]++
      return out
    },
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
      this.agentLogo = home.agent.logo_url || ''
    } catch (e) {
      this.missing = true
      return
    }
    this.timer = setInterval(this.refresh, 20000)
  },
  watch: { onlyFree() { this.page = 1 } },
  beforeDestroy() { clearInterval(this.timer) },
  methods: {
    money,
    medal(rank) { return ['🥇', '🥈', '🥉'][rank - 1] || '🏅' },
    pct(n) { return this.info.lottery.ticket_count ? (n * 100) / this.info.lottery.ticket_count : 0 },
    cls(n) { return (this.info.map.charAt(n - 1) || 'A').toLowerCase() },
    toggle(n) {
      const i = this.selected.indexOf(n)
      if (i >= 0) return this.selected.splice(i, 1)
      if (this.selected.length >= this.info.max_tickets) return this.$message.warning(this.t('max', { n: this.info.max_tickets }))
      this.selected.push(n)
      this.selected.sort((a, b) => a - b)
    },
    lucky() {
      const free = []
      for (let i = 0; i < this.info.map.length; i++) if (this.info.map.charAt(i) === 'A' && this.selected.indexOf(i + 1) < 0) free.push(i + 1)
      if (!free.length || this.selected.length >= this.info.max_tickets) return
      this.toggle(free[Math.floor(Math.random() * free.length)])
    },
    goTo() {
      const n = parseInt(this.jump, 10)
      if (!n || n > this.info.lottery.ticket_count) return
      this.onlyFree = false
      this.page = Math.ceil(n / this.pageSize)
      this.$nextTick(() => {
        const el = document.getElementById('t' + n)
        if (el) {
          el.scrollIntoView({ behavior: 'smooth', block: 'center' })
          el.classList.add('flash')
          setTimeout(() => el.classList.remove('flash'), 1600)
        }
        if (this.cls(n) === 'a') this.toggle(n)
        else this.$message.info(this.t(this.cls(n) === 'p' ? 'paid' : 'waiting'))
      })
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
.lhero { background: linear-gradient(160deg, #0b3d2e 0%, #14804a 100%); color: #fff; padding: 18px 16px 20px; }
.lhero-in { max-width: 1100px; margin: 0 auto; display: flex; gap: 14px; align-items: center; }
.llogo { width: 84px; height: 84px; border-radius: 22px; object-fit: cover; border: 3px solid #ffffff80; flex: none; background: #fff2; display: flex; align-items: center; justify-content: center; font-size: 38px; }
.ltext h1 { margin: 0 0 8px; font-size: 24px; line-height: 1.15; }
.lmeta { display: flex; flex-wrap: wrap; gap: 6px; }
.pill { background: #ffffff26; border-radius: 99px; padding: 4px 11px; font-size: 13px; }
.pill.gold { background: #f5b301; color: #2b1d00; font-weight: 800; }
.prizes { max-width: 1100px; margin: 12px auto 0; display: flex; flex-wrap: wrap; gap: 6px; }
.prizes span { background: #fff; color: #5a3d00; border-radius: 10px; padding: 5px 11px; font-size: 13px; font-weight: 600; }

.tiles { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 16px; }
.tile { border-radius: 14px; padding: 10px 6px; text-align: center; color: #fff; }
.tile b { display: block; font-size: 24px; }
.tile span { font-size: 12px; opacity: .95; }
.tile.a { background: var(--free); }
.tile.r { background: var(--booked); color: #2b2500; }
.tile.p { background: var(--paid); }
.tools { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 14px; }
.jump { width: 170px; }
.chip { border: 1px solid #cfd8d3; background: #fff; border-radius: 99px; padding: 7px 14px; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; }
.chip[disabled] { opacity: .5; }
.legend { display: flex; flex-wrap: wrap; gap: 14px; font-size: 13px; margin: 4px 0 10px; }

.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(56px, 1fr)); gap: 7px; }
.t { border: 2px solid transparent; border-radius: 11px; color: #fff; font-weight: 800; font-size: 15px; padding: 13px 0; transition: transform .1s; }
.t.a { background: var(--free); cursor: pointer; }
.t.a:hover { transform: translateY(-2px); }
.t.r { background: var(--booked); color: #2b2500; opacity: .9; }
.t.p { background: var(--paid); opacity: .85; }
.t:disabled { cursor: not-allowed; }
.t.sel { border-color: #0d47a1; box-shadow: 0 0 0 3px #90caf9; transform: scale(1.06); background: #1565c0; }
.t.flash { animation: flash .5s 3; }
@keyframes flash { 50% { box-shadow: 0 0 0 5px #ffd34d; } }

.pages { margin: 10px 0; }
.bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 50; background: #fff; box-shadow: 0 -4px 16px rgba(0, 0, 0, .18); }
.bar-in { max-width: 1100px; margin: 0 auto; padding: 10px 14px; display: flex; justify-content: space-between; align-items: center; gap: 10px; }
.sel-list { font-weight: 700; word-break: break-word; max-width: 52vw; }
.sel-total { font-size: 13px; color: #3d4a44; }
.bar-btns { display: flex; gap: 8px; flex: none; }
.ghost { border: 1px solid #cfd8d3; background: #fff; border-radius: 12px; padding: 10px 14px; cursor: pointer; }
.go { border: 0; border-radius: 12px; padding: 11px 20px; font-weight: 800; cursor: pointer; color: #1d1600; background: linear-gradient(135deg, #ffd34d, #f5a300); }
.hp { position: absolute; left: -9999px; width: 1px; height: 1px; opacity: 0; }
@media (min-width: 760px) { .llogo { width: 110px; height: 110px; } .ltext h1 { font-size: 32px; } .lhero { padding: 26px 24px; } .grid { grid-template-columns: repeat(auto-fill, minmax(64px, 1fr)); } }
</style>
