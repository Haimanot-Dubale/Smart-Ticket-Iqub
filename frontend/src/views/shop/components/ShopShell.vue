<template>
  <div class="shop">
    <header class="shop-head">
      <div class="brand" @click="$emit('home')">
        <span class="logo">🎟</span>
        <div>
          <div class="agent">{{ title || 'Smart Ticket Iqub' }}</div>
          <div v-if="code" class="code">{{ code }}</div>
        </div>
      </div>
      <el-button size="mini" round @click="$emit('lang')">{{ langLabel }}</el-button>
    </header>
    <main class="shop-body"><slot /></main>
    <footer class="shop-foot">Smart Ticket Iqub</footer>
  </div>
</template>

<script>
export default {
  name: 'ShopShell',
  props: { title: { type: String, default: '' }, code: { type: String, default: '' }, langLabel: { type: String, default: '' }}
}
</script>

<style scoped>
.shop { min-height: 100vh; background: #f4f6f8; color: #222; }
.shop-head { display: flex; justify-content: space-between; align-items: center; padding: 10px 14px; background: #1b5e20; color: #fff; position: sticky; top: 0; z-index: 10; }
.brand { display: flex; align-items: center; gap: 10px; cursor: pointer; }
.logo { font-size: 26px; }
.agent { font-weight: 700; font-size: 16px; line-height: 1.2; }
.code { font-size: 12px; opacity: .8; letter-spacing: 1px; }
.shop-body { max-width: 760px; margin: 0 auto; padding: 14px 12px 90px; }
.shop-foot { text-align: center; color: #999; font-size: 12px; padding: 16px; }
</style>
