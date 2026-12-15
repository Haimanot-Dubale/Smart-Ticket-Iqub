<template>
  <router-link to="/bookings" class="right-menu-item hover-effect bell" title="Customer bookings">
    <el-badge :value="pending" :hidden="!pending" type="danger"><i class="el-icon-bell" /></el-badge>
  </router-link>
</template>

<script>
import { bookingSummary } from '@/api/iqub'

export default {
  name: 'BookingBell',
  data() { return { pending: 0, latest: null, timer: null }},
  created() {
    this.check()
    this.timer = setInterval(this.check, 15000)
  },
  beforeDestroy() { clearInterval(this.timer) },
  methods: {
    async check() {
      try {
        const s = await bookingSummary()
        if (this.latest !== null && s.latest_id > this.latest) this.alert(s.pending)
        this.latest = s.latest_id
        this.pending = s.pending
      } catch (e) { /* offline: try again next time */ }
    },
    alert(count) {
      this.$notify({ title: 'New customer booking', message: count + ' booking(s) waiting for your decision.', type: 'warning', duration: 10000, onClick: () => this.$router.push('/bookings') })
      try {
        const Ctx = window.AudioContext || window.webkitAudioContext
        const ctx = new Ctx()
        const osc = ctx.createOscillator()
        const gain = ctx.createGain()
        gain.gain.value = 0.15
        osc.frequency.value = 880
        osc.connect(gain)
        gain.connect(ctx.destination)
        osc.start()
        setTimeout(() => { osc.stop(); ctx.close() }, 350)
      } catch (e) { /* browsers block sound until the first click */ }
    }
  }
}
</script>
