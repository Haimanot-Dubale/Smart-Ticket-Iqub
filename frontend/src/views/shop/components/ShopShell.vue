<template>
  <div class="shop">
    <header class="sx-top">
      <div class="sx-top-in">
        <div class="sx-brand" @click="$emit('home')">
          <img v-if="logo" :src="logo" alt="" class="sx-mini">
          <span v-else class="sx-mini ph">🎟</span>
          <b>{{ title || 'Smart Ticket Iqub' }}</b>
        </div>
        <button type="button" class="sx-lang" @click="$emit('lang')">🌐 {{ langLabel }}</button>
      </div>
    </header>
    <slot name="hero" />
    <main class="sx-main"><slot /></main>
    <footer class="sx-foot">Smart Ticket Iqub · {{ code }}</footer>
  </div>
</template>

<script>
export default {
  name: 'ShopShell',
  props: {
    title: { type: String, default: '' },
    code: { type: String, default: '' },
    logo: { type: String, default: '' },
    langLabel: { type: String, default: '' }
  }
}
</script>

<style>
.shop { min-height: 100vh; background: #f3f5f7; color: #1d2b25; font-family: -apple-system, 'Segoe UI', Roboto, 'Noto Sans Ethiopic', 'Abyssinica SIL', sans-serif; --g1: #0b3d2e; --g2: #14804a; --gold: #f5b301; --free: #2e8b3d; --booked: #f5c518; --paid: #d32f2f; }
.shop * { box-sizing: border-box; }
.sx-top { position: sticky; top: 0; z-index: 30; background: rgba(11, 61, 46, .96); backdrop-filter: blur(6px); color: #fff; }
.sx-top-in { max-width: 1100px; margin: 0 auto; padding: 8px 14px; display: flex; align-items: center; justify-content: space-between; }
.sx-brand { display: flex; align-items: center; gap: 10px; cursor: pointer; min-width: 0; }
.sx-brand b { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 55vw; }
.sx-mini { width: 32px; height: 32px; border-radius: 9px; object-fit: cover; background: #fff3; display: inline-flex; align-items: center; justify-content: center; }
.sx-lang { border: 1px solid #fff6; background: transparent; color: #fff; border-radius: 99px; padding: 5px 12px; cursor: pointer; font-size: 13px; }
.sx-main { max-width: 1100px; margin: 0 auto; padding: 0 14px 100px; }
.sx-foot { text-align: center; color: #8a9690; font-size: 12px; padding: 20px; }
.sx-h2 { font-size: 20px; margin: 28px 0 12px; display: flex; align-items: center; gap: 8px; }
.sx-card { background: #fff; border-radius: 16px; padding: 16px; box-shadow: 0 2px 10px rgba(16, 40, 30, .07); }
.sx-muted { color: #6d7a74; font-size: 13px; }
.sx-meter { display: flex; height: 12px; border-radius: 99px; overflow: hidden; background: #e8ece9; }
.sx-meter i { display: block; height: 100%; }
.sx-meter .p, .sx-dot.p { background: var(--paid); }
.sx-meter .r, .sx-dot.r { background: var(--booked); }
.sx-meter .a, .sx-dot.a { background: var(--free); }
.sx-dot { display: inline-block; width: 11px; height: 11px; border-radius: 3px; margin-right: 5px; vertical-align: -1px; }
.sx-stats { display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: 13px; margin-top: 8px; }
.sx-big { width: 100%; border: 0; border-radius: 14px; padding: 14px 18px; font-size: 17px; font-weight: 700; cursor: pointer; color: #1d1600; background: linear-gradient(135deg, #ffd34d, #f5a300); box-shadow: 0 6px 18px rgba(245, 163, 0, .45); }
.sx-big:active { transform: translateY(1px); }
.sx-big[disabled] { opacity: .55; cursor: not-allowed; }
@media (min-width: 760px) { .sx-top-in, .sx-main { padding-left: 24px; padding-right: 24px; } }
</style>
