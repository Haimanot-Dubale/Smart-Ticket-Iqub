<template>
  <div class="app-container">
    <el-button type="primary" icon="el-icon-plus" style="margin-bottom:12px" @click="openForm">New account</el-button>
    <el-table :data="items" border>
      <el-table-column prop="name" label="Name" />
      <el-table-column prop="username" label="Username" />
      <el-table-column prop="phone" label="Phone" />
      <el-table-column prop="agent_code" label="Shop code" width="110" />
      <el-table-column prop="role" label="Role" width="110" />
      <el-table-column label="Active" width="90">
        <template slot-scope="{ row }"><el-switch :value="row.is_active" @change="toggle(row, $event)" /></template>
      </el-table-column>
      <el-table-column width="170">
        <template slot-scope="{ row }"><el-button size="mini" @click="reset(row)">Reset password</el-button></template>
      </el-table-column>
    </el-table>

    <el-dialog title="New account" :visible.sync="dialog" width="420px">
      <el-form label-position="top">
        <el-form-item label="Full name"><el-input v-model="form.name" /></el-form-item>
        <el-form-item label="Username"><el-input v-model="form.username" /></el-form-item>
        <el-form-item label="Phone"><el-input v-model="form.phone"><template slot="prepend">+251</template></el-input></el-form-item>
        <el-form-item v-if="form.role === 'agent'" label="Shop code (optional, leave empty to generate)"><el-input v-model="form.agent_code" maxlength="10" /></el-form-item>
        <el-form-item label="Role">
          <el-radio-group v-model="form.role">
            <el-radio label="agent">Agent</el-radio>
            <el-radio v-if="isSuper" label="admin">Admin</el-radio>
          </el-radio-group>
        </el-form-item>
      </el-form>
      <span slot="footer"><el-button type="primary" @click="create">Create</el-button></span>
    </el-dialog>
  </div>
</template>

<script>
import { users, createUser, setUserActive, resetUserPassword } from '@/api/iqub'

export default {
  name: 'Accounts',
  data() {
    return { items: [], dialog: false, form: {}}
  },
  computed: {
    isSuper() { return this.$store.getters.user.role === 'super_admin' }
  },
  created() { this.load() },
  methods: {
    async load() { this.items = await users() },
    openForm() {
      this.form = { name: '', username: '', phone: '', agent_code: '', role: 'agent' }
      this.dialog = true
    },
    async create() {
      const result = await createUser(this.form)
      this.dialog = false
      this.credentials(result)
      this.load()
    },
    async toggle(row, value) {
      await setUserActive(row.id, value)
      this.load()
    },
    async reset(row) {
      const ok = await this.$confirm(`Reset the password of ${row.username}?`, 'Reset password').catch(() => false)
      if (ok) this.credentials(await resetUserPassword(row.id))
    },
    credentials({ user, password }) {
      this.$alert(
        `Username: ${user.username}\nTemporary password: ${password}\n\nWrite these down now. The password is shown only once.`,
        'Credentials', { customClass: 'credentials-box', closeOnClickModal: false }
      )
    }
  }
}
</script>

<style>
.credentials-box .el-message-box__message p { white-space: pre-line; user-select: all; }
</style>
