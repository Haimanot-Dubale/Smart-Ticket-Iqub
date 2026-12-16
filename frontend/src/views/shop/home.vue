<template>
  <shop-shell :title="shop ? shop.agent.name : ''" :logo="shop && shop.agent.logo_url ? shop.agent.logo_url : ''" :code="code" :lang-label="t('lang')" @lang="toggleLang" @home="scrollTop">
    <template slot="hero">
      <section class="hero">
        <div class="hero-in">
          <template v-if="shop">
            <img v-if="shop.agent.logo_url" :src="shop.agent.logo_url" class="hero-logo" alt="">
            <div v-else class="hero-logo ph">🎟</div>
            <h1>{{ shop.agent.name }}</h1>
            <p class="tag">{{ shop.agent.message || t('tagline') }}</p>
            <button type="button" class="cta" @click="start">🎟 {{ t('buy') }}</button>
            <div class="hero-stats">
              <div><b>{{ shop.totals.active }}</b><span>{{ t('stActive') }}</span></div>
              <div><b>{{ shop.totals.available }}</b><span>{{ t('stFree') }}</span></div>
              <div><b>{{ shop.totals.winners }}</b><span>{{ t('stWinners') }}</span></div>
            </div>
          </template>
          <div v-else-if="missing" class="hero-miss">{{ t('notAvailable') }}</div>
          <div v-else class="hero-miss">…</div>
        </div>
      </section>
    </template>

    <template v-if="shop">
      <el-alert v-if="!shop.accepting && shop.active.length" :title="t('notAccepting')" type="warning" :closable="false" show-icon style="margin-top:14px" />

      <h2 id="lotteries" class="sx-h2">🔥 {{ t('lotteries') }}</h2>
      <div v-if="!shop.active.length" class="sx-card sx-muted">{{ t('noLottery') }}</div>
      <div class="ads">
        <article v-for="l in shop.active" :key="l.code" class="ad">
          <div class="ad-media">
            <img v-if="l.logo_url" :src="l.logo_url" class="ad-logo" alt="">
            <div v-else class="ad-logo ph">🎟</div>
            <div class="ad-badges">
              <span class="badge round">{{ t('round') }} {{ l.round_no }}</span>
              <span v-if="l.available === 0" class="badge hot">{{ t('soldOut') }}</span>
              <span v-else-if="l.available / l.ticket_count <= 0.1" class="badge hot">🔥 {{ t('almost') }}</span>
            </div>
            <div class="ad-price"><small>{{ t('price') }}</small>{{ money(l.price) }}</div>
          </div>
          <div class="ad-body">
            <h3>{{ l.name }}</h3>
            <div v-if="l.prizes.length" class="first-prize">
              <small>🏆 {{ t('firstPrize') }}</small>
              <b>{{ l.prizes[0].description }}</b>
            </div>
            <div v-if="l.prizes.length > 1" class="more-prizes">
              <span v-for="p in l.prizes.slice(1)" :key="p.rank">{{ medal(p.rank) }} {{ p.description }}</span>
            </div>

            <div class="sx-muted live">{{ t('liveBoard') }}</div>
            <div class="mosaic">
              <i v-for="(c, i) in mosaic(l)" :key="i" :class="c" />
            </div>
            <div class="sx-meter">
              <i class="p" :style="{ width: pct(l.paid, l) + '%' }" />
              <i class="r" :style="{ width: pct(l.reserved, l) + '%' }" />
              <i class="a" :style="{ width: pct(l.available, l) + '%' }" />
            </div>
            <div class="sx-stats">
              <span><i class="sx-dot a" />{{ t('freeShort') }}: <b>{{ l.available }}</b></span>
              <span><i class="sx-dot r" />{{ t('bookedShort') }}: <b>{{ l.reserved }}</b></span>
              <span><i class="sx-dot p" />{{ t('paidShort') }}: <b>{{ l.paid }}</b></span>
            </div>
            <div v-if="l.draw_date" class="draw">📅 {{ l.draw_date }} · ⏳ {{ countdown(l.draw_date) }}</div>
            <button type="button" class="sx-big" :disabled="l.available === 0" @click="go(l)">{{ t('choose') }} →</button>
          </div>
        </article>
      </div>

      <h2 class="sx-h2">✨ {{ t('howTitle') }}</h2>
      <div class="how">
        <div class="sx-card"><span>1</span><b>{{ t('how1t') }}</b><p class="sx-muted">{{ t('how1d') }}</p></div>
        <div class="sx-card"><span>2</span><b>{{ t('how2t') }}</b><p class="sx-muted">{{ t('how2d') }}</p></div>
        <div class="sx-card"><span>3</span><b>{{ t('how3t') }}</b><p class="sx-muted">{{ t('how3d') }}</p></div>
      </div>

      <template v-if="shop.drawn.length">
        <h2 class="sx-h2">🏆 {{ t('previous') }}</h2>
        <div class="past">
          <article v-for="d in visibleDrawn" :key="d.code" class="sx-card pcard">
            <div class="phead">
              <img v-if="d.logo_url" :src="d.logo_url" class="plogo" alt="">
              <div v-else class="plogo ph">🎟</div>
              <div>
                <b>{{ d.name }}</b> <span class="sx-muted">· {{ t('round') }} {{ d.round_no }}</span>
                <div class="sx-muted">{{ t('drawnOn') }} {{ day(d.drawn_at) }} · {{ d.paid }}/{{ d.ticket_count }} {{ t('soldTickets') }}</div>
              </div>
            </div>
            <ol class="winners">
              <li v-for="w in d.winners" :key="w.rank">
                <span class="medal">{{ medal(w.rank) }}</span>
                <div class="wmain"><b>#{{ w.number }}</b> <span>{{ w.name }}</span><div class="sx-muted">{{ w.prize }}</div></div>
                <span class="sx-muted">{{ w.phone }}</span>
              </li>
            </ol>
            <router-link :to="'/results/' + d.code" class="more">{{ t('fullResult') }} →</router-link>
          </article>
        </div>
        <button v-if="shop.drawn.length > 2 && !showAll" type="button" class="linkbtn" @click="showAll = true">{{ t('showMore') }} ({{ shop.drawn.length - 2 }})</button>
      </template>

      <h2 class="sx-h2">🔎 {{ t('myBookings') }}</h2>
      <div class="sx-card">
        <div v-if="mine.length" class="refs">
          <span v-for="r in mine" :key="r" class="ref" @click="$router.push('/a/' + code + '/booking/' + r)">{{ r }}</span>
        </div>
        <el-input v-model="ref" :placeholder="t('refPlaceholder')" maxlength="8" @keyup.enter.native="openRef">
          <el-button slot="append" @click="openRef">{{ t('open') }}</el-button>
        </el-input>
        <p style="margin:10px 0 0"><router-link to="/check">🎫 {{ t('check') }}</router-link></p>
      </div>

      <h2 class="sx-h2">📣 {{ t('share') }}</h2>
      <div class="share">
        <a :href="'https://t.me/share/url?url=' + enc">Telegram</a>
        <a :href="'https://www.facebook.com/sharer/sharer.php?u=' + enc">Facebook</a>
        <a :href="'https://wa.me/?text=' + enc">WhatsApp</a>
        <button type="button" @click="copyLink">{{ t('copyLink') }}</button>
      </div>

      <a v-if="shop.agent.phone" :href="'tel:' + shop.agent.phone" class="fab">📞 {{ t('call') }}</a>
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
    return { shop: null, missing: false, ref: '', mine: [], showAll: false, timer: null }
  },
  computed: {
    code() { return this.$route.params.code.toUpperCase() },
    enc() { return encodeURIComponent(location.href.split('?')[0]) },
    visibleDrawn() { return this.showAll ? this.shop.drawn : this.shop.drawn.slice(0, 2) }
  },
  async created() {
    this.mine = remember.get('iqub_bookings_' + this.code, [])
    await this.load()
    this.timer = setInterval(this.load, 30000)
  },
  beforeDestroy() { clearInterval(this.timer) },
  methods: {
    money,
    async load() {
      try { this.shop = await shopHome(this.code) } catch (e) { if (!this.shop) this.missing = true }
    },
    scrollTop() { window.scrollTo({ top: 0, behavior: 'smooth' }) },
    start() {
      if (this.shop.active.length === 1) return this.go(this.shop.active[0])
      const el = document.getElementById('lotteries')
      if (el) el.scrollIntoView({ behavior: 'smooth' })
    },
    go(l) { this.$router.push('/a/' + this.code + '/lottery/' + l.code) },
    pct(n, l) { return l.ticket_count ? (n * 100) / l.ticket_count : 0 },
    medal(rank) { return ['🥇', '🥈', '🥉'][rank - 1] || '🏅' },
    day(value) { return value ? new Date(value).toLocaleDateString('en-GB', { timeZone: 'Africa/Addis_Ababa' }) : '' },
    mosaic(l) {
      const cells = Math.min(60, l.ticket_count)
      const out = []
      for (let i = 0; i < cells; i++) {
        const c = l.map.charAt(Math.floor((i * l.ticket_count) / cells))
        out.push(c === 'P' ? 'p' : (c === 'R' ? 'r' : 'a'))
      }
      return out
    },
    countdown(date) {
      const days = Math.ceil((new Date(date + 'T23:59:59').getTime() - Date.now()) / 86400000) - 1
      if (days < 0) return this.t('passed')
      if (days === 0) return this.t('today')
      if (days === 1) return this.t('tomorrow')
      return this.t('daysLeft', { n: days })
    },
    openRef() {
      const ref = this.ref.trim().toUpperCase()
      if (ref) this.$router.push('/a/' + this.code + '/booking/' + ref)
    },
    copyLink() {
      if (navigator.clipboard) navigator.clipboard.writeText(location.href.split('?')[0]).then(() => this.$message.success(this.t('copied')), () => {})
    }
  }
}
</script>

<style scoped>
.hero { background: radial-gradient(1200px 400px at 80% -10%, #1fa862 0%, transparent 60%), linear-gradient(160deg, #0b3d2e 0%, #14804a 100%); color: #fff; padding: 26px 16px 34px; text-align: center; position: relative; overflow: hidden; }
.hero::after { content: '🎟 🏆 🎟 🏆 🎟'; position: absolute; left: 0; right: 0; bottom: -6px; font-size: 26px; letter-spacing: 26px; opacity: .08; white-space: nowrap; }
.hero-in { max-width: 700px; margin: 0 auto; position: relative; z-index: 1; }
.hero-logo { width: 96px; height: 96px; border-radius: 26px; object-fit: cover; border: 3px solid #ffffff90; box-shadow: 0 8px 24px rgba(0, 0, 0, .3); background: #fff2; display: inline-flex; align-items: center; justify-content: center; font-size: 44px; }
.hero h1 { margin: 12px 0 4px; font-size: 28px; line-height: 1.15; }
.tag { margin: 0 auto 16px; max-width: 520px; opacity: .92; }
.cta { border: 0; border-radius: 99px; padding: 15px 34px; font-size: 20px; font-weight: 800; color: #1d1600; background: linear-gradient(135deg, #ffd34d, #f5a300); box-shadow: 0 8px 22px rgba(245, 163, 0, .5); cursor: pointer; animation: pulse 2.2s infinite; }
@keyframes pulse { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.04); } }
.hero-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 22px; }
.hero-stats div { background: #ffffff1c; border-radius: 14px; padding: 10px 6px; }
.hero-stats b { display: block; font-size: 22px; }
.hero-stats span { font-size: 12px; opacity: .85; }
.hero-miss { padding: 30px 0; font-size: 18px; }

.ads { display: grid; grid-template-columns: 1fr; gap: 16px; }
.ad { background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 6px 22px rgba(16, 40, 30, .12); display: flex; flex-direction: column; }
.ad-media { position: relative; height: 190px; background: linear-gradient(135deg, #0b3d2e, #1fa862); display: flex; align-items: center; justify-content: center; overflow: hidden; }
.ad-logo { width: 100%; height: 100%; object-fit: cover; }
.ad-logo.ph { display: flex; align-items: center; justify-content: center; font-size: 72px; width: auto; height: auto; }
.ad-media::after { content: ''; position: absolute; inset: 0; background: linear-gradient(to top, rgba(0, 0, 0, .55), transparent 55%); }
.ad-badges { position: absolute; top: 10px; left: 10px; display: flex; gap: 6px; z-index: 2; flex-wrap: wrap; }
.badge { padding: 4px 10px; border-radius: 99px; font-size: 12px; font-weight: 700; background: #fff; color: #0b3d2e; }
.badge.hot { background: #d32f2f; color: #fff; }
.ad-price { position: absolute; right: 12px; bottom: 10px; z-index: 2; color: #fff; font-size: 24px; font-weight: 800; text-align: right; text-shadow: 0 2px 6px #0008; }
.ad-price small { display: block; font-size: 11px; font-weight: 500; opacity: .85; }
.ad-body { padding: 14px 16px 18px; display: flex; flex-direction: column; gap: 8px; }
.ad-body h3 { margin: 0; font-size: 21px; }
.first-prize { background: linear-gradient(135deg, #fff4cc, #ffe08a); border-radius: 12px; padding: 8px 12px; }
.first-prize small { display: block; color: #8a6200; font-weight: 600; }
.first-prize b { font-size: 20px; color: #5a3d00; }
.more-prizes { display: flex; flex-wrap: wrap; gap: 6px; font-size: 13px; }
.more-prizes span { background: #f0f3f1; border-radius: 99px; padding: 3px 10px; }
.live { margin-top: 4px; }
.mosaic { display: grid; grid-template-columns: repeat(auto-fill, minmax(11px, 1fr)); gap: 3px; }
.mosaic i { height: 11px; border-radius: 3px; }
.mosaic .a { background: var(--free); }
.mosaic .r { background: var(--booked); }
.mosaic .p { background: var(--paid); }
.draw { font-size: 14px; color: #3d4a44; }

.how { display: grid; grid-template-columns: 1fr; gap: 10px; }
.how .sx-card { position: relative; padding-left: 58px; }
.how span { position: absolute; left: 14px; top: 14px; width: 32px; height: 32px; border-radius: 50%; background: var(--g2); color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; }
.how p { margin: 4px 0 0; }

.past { display: grid; grid-template-columns: 1fr; gap: 14px; }
.phead { display: flex; gap: 12px; align-items: center; margin-bottom: 10px; }
.plogo { width: 54px; height: 54px; border-radius: 14px; object-fit: cover; flex: none; background: #e9efec; display: flex; align-items: center; justify-content: center; font-size: 26px; }
.winners { list-style: none; margin: 0; padding: 0; }
.winners li { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-top: 1px solid #eef1ef; }
.medal { font-size: 26px; width: 34px; text-align: center; }
.wmain { flex: 1; min-width: 0; }
.more { display: inline-block; margin-top: 8px; font-weight: 600; }
.linkbtn { display: block; margin: 12px auto 0; border: 1px solid #c9d3ce; background: #fff; border-radius: 99px; padding: 8px 20px; cursor: pointer; }

.refs { margin-bottom: 10px; }
.ref { display: inline-block; background: #e8f5ec; color: #0b3d2e; border-radius: 8px; padding: 4px 10px; margin: 0 6px 6px 0; font-weight: 700; letter-spacing: 1px; cursor: pointer; }
.share { display: flex; flex-wrap: wrap; gap: 8px; }
.share a, .share button { background: #fff; border: 1px solid #d3dcd7; border-radius: 99px; padding: 9px 18px; color: #0b3d2e; text-decoration: none; cursor: pointer; font-size: 14px; }
.fab { position: fixed; right: 14px; bottom: 16px; z-index: 40; background: #0b3d2e; color: #fff; border-radius: 99px; padding: 12px 18px; text-decoration: none; font-weight: 700; box-shadow: 0 6px 18px rgba(0, 0, 0, .3); }

@media (min-width: 760px) {
  .hero { padding: 44px 24px 54px; }
  .hero h1 { font-size: 38px; }
  .ads { grid-template-columns: repeat(2, 1fr); }
  .how { grid-template-columns: repeat(3, 1fr); }
  .past { grid-template-columns: repeat(2, 1fr); }
}
</style>
