<template>
  <div class="login">
    <el-card class="box">
      <h2>Smart Ticket Iqub</h2>
      <el-form @submit.native.prevent="submit">
        <el-form-item><el-input v-model="username" placeholder="Username" prefix-icon="el-icon-user" autocomplete="username" /></el-form-item>
        <el-form-item><el-input v-model="password" placeholder="Password" prefix-icon="el-icon-lock" show-password autocomplete="current-password" /></el-form-item>
        <el-button type="primary" native-type="submit" :loading="loading" :disabled="!username || !password" style="width:100%">Log in</el-button>
      </el-form>
      <p style="margin-top:16px"><router-link to="/check">Check my ticket</router-link></p>
    </el-card>
  </div>
</template>

<script>
export default {
  name: 'Login',
  data() {
    return { username: '', password: '', loading: false }
  },
  methods: {
    async submit() {
      this.loading = true
      try {
        await this.$store.dispatch('user/login', { username: this.username, password: this.password })
        this.$router.push(this.$route.query.redirect || '/').catch(() => {})
      } catch (e) {
        this.password = ''
      } finally {
        this.loading = false
      }
    }
  }
}
</script>

<style scoped>
.login { min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #2d3a4b; padding: 16px; }
.box { width: 360px; max-width: 100%; text-align: center; }
</style>
