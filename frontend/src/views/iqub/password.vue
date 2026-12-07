<template>
  <div class="app-container" style="max-width:420px">
    <el-alert v-if="$store.getters.user.must_change_password" title="Replace your temporary password to continue." type="warning" :closable="false" />
    <el-form label-position="top" @submit.native.prevent="save">
      <el-form-item label="Current password"><el-input v-model="form.current_password" show-password /></el-form-item>
      <el-form-item label="New password (8+ characters, letters and numbers)"><el-input v-model="form.password" show-password /></el-form-item>
      <el-form-item label="Repeat new password"><el-input v-model="form.password_confirmation" show-password /></el-form-item>
      <el-button type="primary" native-type="submit">Change password</el-button>
    </el-form>
  </div>
</template>

<script>
import { changePassword } from '@/api/user'

export default {
  name: 'Password',
  data() {
    return { form: { current_password: '', password: '', password_confirmation: '' }}
  },
  methods: {
    async save() {
      const user = await changePassword(this.form)
      this.$store.commit('user/SET_PROFILE', user)
      this.$message.success('Password changed')
      this.$router.push('/')
    }
  }
}
</script>
