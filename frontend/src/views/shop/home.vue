<template>
  <shop-shell :title="shop ? shop.agent.name : ''" :code="code" :lang-label="t('lang')" @lang="toggleLang" @home="$router.push('/a/' + code)">
    <el-alert v-if="missing" :title="t('notAvailable')" type="error" :closable="false" show-icon />
    <template v-if="shop">
      <p v-if="shop.agent.message" class="msg">{{ shop.agent.message }}</p>

      <el-button type="success" class="buy" @click="start">🎟 {{ t('buy') }}</el-button>

      <div v-if="open">
        <h3>{{ t('lotteries') }}</h3>
        <p v-if="!shop.active.length" class="muted">{{ t('noLottery') }}</p>
        <el-alert v-if="!shop.accepting && shop.active.length" :title="t('notAccepting')" type="warning" :closable="false" show-icon />
        <div v-for="l in shop.active" :key="l.code" class="card">
          <div class="row">
            <b>{{ l.name }}</b>
            <span class="muted">{{ t('round') }} {{ l.round_no }}</span>
          </div>
          <div class="muted">{{ t('price') }}: {{ money(l.price) }} <span v-if="l.draw_date">· {{ t('drawDate') }}: {{ l.draw_date }}</span></div>
          <el-progress :percentage="percent(l)" :show-text="false" status="success" style="margin:8px 0" />
          <div class="muted">{{ l.available }} {{ t('left') }}</div>
          <ul class="prizes"><li v-for="p in l.prizes" :key="p.rank">{{ t('rank') }} {{ p.rank }}: {{ p.description }}</li></ul>
          <el-button type="primary" size="small" @click="go(l)">{{ t('choose') }}</el-button>
        </div>
      </div>

      <h3>{{ t('myBookings') }}</h3>
      <div v-if="mine.length" class="refs">
        <el-tag v-for="r in mine" :key="r" class="ref" @click.native="$router.push('/a/' + code + '/booking/' + r)">{{ r }}</el-tag>
      </div>
      <el-input v-model="ref" :placeholder="t('refPlaceholder')" maxlength="8" @keyup.enter.native="openRef">
        <el-button slot="append" @click="openRef">{{ t('open') }}</el-button>
      </el-input>
      <p><router-link to="/check">{{ t('check') }}</router-link></p>

      <template v-if="shop.drawn.length">
        <h3>{{ t('results') }}</h3>
        <div v-for="d in shop.drawn" :key="d.code" class="card">
          <b>{{ d.name }}</b> <span class="muted">{{ t('round') }} {{ d.round_no }}</span>
          <el-table :data="d.winners" size="mini" style="margin-top:6px">
            <el-table-column prop="rank" :label="t('rank')" width="60" />
            <el-table-column prop="number" :label="t('ticket')" width="70" />
            <el-table-column prop="prize" label="🏆" />
            <el-table-column prop="name" :label="t('winner')" />
            <el-table-column prop="phone" :label="t('phone')" />
          </el-table>
        </div>
      </template>

      <p v-if="shop.agent.phone" class="center"><a :href="'tel:' + shop.agent.phone">📞 {{ t('call') }}: {{ shop.agent.phone }}</a></p>
    </template>
  </shop-shell>
</template>

<script>
import ShopShell from './components/ShopShell'
import i18n, { remember } from './i18n'
import { shopHome, money } from '@/api/iqub'

export default {
  name: 'ShopHome',
  components: { ShopShell },
  mixins: [i18n],
  data() {
    return { shop: null, missing: false, open: false, ref: '', mine: [] }
  },
  computed: {
    code() { return this.$route.params.code.toUpperCase() }
  },
  async created() {
    this.mine = remember.get('iqub_bookings_' + this.code, [])
    try {
      this.shop = await shopHome(this.code)
    } catch (e) {
      this.missing = true
    }
  },
  methods: {
    money,
    percent(l) { return l.ticket_count ? Math.round(((l.ticket_count - l.available) / l.ticket_count) * 100) : 0 },
    start() {
      if (this.shop.active.length === 1) return this.go(this.shop.active[0])
      this.open = true
    },
    go(l) { this.$router.push('/a/' + this.code + '/lottery/' + l.code) },
    openRef() {
      const ref = this.ref.trim().toUpperCase()
      if (ref) this.$router.push('/a/' + this.code + '/booking/' + ref)
    }
  }
}
</script>

<style scoped>
.buy { width: 100%; font-size: 20px; padding: 18px; margin: 8px 0 4px; }
.card { background: #fff; border-radius: 10px; padding: 12px; margin-bottom: 10px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
.row { display: flex; justify-content: space-between; }
.muted { color: #777; font-size: 13px; }
.msg { background: #fff8e1; padding: 10px; border-radius: 8px; }
.prizes { margin: 6px 0; padding-left: 18px; font-size: 14px; }
.refs { margin-bottom: 8px; }
.ref { cursor: pointer; margin-right: 6px; letter-spacing: 1px; }
.center { text-align: center; margin-top: 20px; }
</style>
