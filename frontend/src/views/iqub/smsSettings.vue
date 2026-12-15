<template>
  <div v-loading="!data" class="app-container">
    <template v-if="data">
      <el-alert
        v-if="!data.providers.some(p => p.enabled)"
        type="error" show-icon :closable="false" style="margin-bottom:12px"
        title="No SMS provider is enabled. Customers are not receiving any messages."
      />
      <el-tabs v-model="tab">
        <el-tab-pane label="Providers" name="providers">
          <p style="color:#606266">
            Enable one or more providers and enter the credentials from your provider's dashboard. Messages try the
            lowest priority number first and use the next provider only if the first one rejects the message.
            Always press <b>Send test</b> and read the reply.
          </p>
          <el-button type="primary" size="small" icon="el-icon-plus" style="margin-bottom:12px" @click="addProvider">Add other provider</el-button>
          <el-table :data="data.providers" border>
            <el-table-column prop="label" label="Provider" />
            <el-table-column label="Status" width="170">
              <template slot-scope="{ row }">
                <el-tag :type="row.enabled ? 'success' : 'info'">{{ row.enabled ? 'Enabled' : 'Off' }}</el-tag>
                <el-tag v-if="!row.config.url" type="warning" style="margin-left:4px">No address</el-tag>
              </template>
            </el-table-column>
            <el-table-column prop="priority" label="Priority" width="90" />
            <el-table-column label="Key saved" width="100">
              <template slot-scope="{ row }">{{ row.has.token || row.has.password ? 'yes' : 'no' }}</template>
            </el-table-column>
            <el-table-column width="170">
              <template slot-scope="{ row }">
                <el-button size="mini" type="primary" @click="edit(row)">Configure</el-button>
                <el-button size="mini" type="danger" plain icon="el-icon-delete" @click="remove(row)" />
              </template>
            </el-table-column>
          </el-table>
        </el-tab-pane>

        <el-tab-pane label="Message templates" name="templates">
          <el-card v-for="t in templates" :key="t.key" shadow="never" style="margin-bottom:12px">
            <div slot="header">
              <b>{{ t.label }}</b>
              <el-switch v-model="t.enabled" style="float:right" active-text="Send" />
            </div>
            <el-input v-model="t.body" type="textarea" :rows="3" maxlength="480" show-word-limit />
            <div style="margin:8px 0">
              Insert:
              <el-button v-for="p in data.template_placeholders" :key="p" size="mini" @click="insert(t, p)">{{ ph(p) }}</el-button>
            </div>
            <p style="color:#606266">Preview: {{ preview(t.body) }}</p>
            <p style="color:#909399;font-size:12px">{{ smsInfo(preview(t.body)) }}</p>
            <el-button type="primary" size="small" @click="saveTemplate(t)">Save template</el-button>
          </el-card>
          <p style="color:#909399;font-size:12px">
            {prize} and {rank} are filled only in the Winner message. Amharic text is allowed, but it fits fewer
            characters per SMS, so keep it short.
          </p>
        </el-tab-pane>
        <el-tab-pane label="Public announcement" name="announce" lazy>
          <announce-settings />
        </el-tab-pane>
      </el-tabs>

      <el-dialog :title="'Configure ' + form.label" :visible.sync="dialog" width="680px" top="4vh">
        <el-alert v-if="form.config.note" :title="form.config.note" type="info" :closable="false" style="margin-bottom:12px" />
        <el-form label-width="150px" size="small">
          <el-form-item label="Name"><el-input v-model="form.label" /></el-form-item>
          <el-form-item label="Enabled"><el-switch v-model="form.enabled" /></el-form-item>
          <el-form-item label="Priority"><el-input-number v-model="form.priority" :min="1" :max="999" /> lower number is tried first</el-form-item>

          <el-divider content-position="left">Credentials (saved encrypted, never shown again)</el-divider>
          <el-form-item label="API key / token">
            <el-input v-model="secrets.token" type="password" show-password :placeholder="form.has.token ? 'Saved. Type to replace.' : 'Not set'" />
            <el-button v-if="form.has.token" type="text" @click="clear.push('token')">remove saved</el-button>
          </el-form-item>
          <el-form-item label="Username">
            <el-input v-model="secrets.username" :placeholder="form.has.username ? 'Saved. Type to replace.' : 'Not set'" />
          </el-form-item>
          <el-form-item label="Password">
            <el-input v-model="secrets.password" type="password" show-password :placeholder="form.has.password ? 'Saved. Type to replace.' : 'Not set'" />
          </el-form-item>
          <el-form-item label="Sender name"><el-input v-model="form.config.sender" placeholder="e.g. MYIQUB (leave empty if none)" /></el-form-item>
          <el-form-item label="Identifier ID"><el-input v-model="form.config.identifier" placeholder="Identifier / shortcode ID from the provider" /></el-form-item>

          <el-divider content-position="left">How to send (from the provider's API documentation)</el-divider>
          <el-form-item label="API address (URL)"><el-input v-model="form.config.url" placeholder="https://..." /></el-form-item>
          <el-form-item label="Method">
            <el-radio-group v-model="form.config.method"><el-radio-button label="POST" /><el-radio-button label="GET" /></el-radio-group>
          </el-form-item>
          <el-form-item v-if="form.config.method === 'POST'" label="Body format">
            <el-select v-model="form.config.body_format">
              <el-option value="json" label="JSON" /><el-option value="form" label="Form fields" /><el-option value="query" label="In the address (query)" />
            </el-select>
          </el-form-item>
          <el-form-item label="Authentication">
            <el-select v-model="form.config.auth">
              <el-option value="none" label="None (key goes in the fields below)" />
              <el-option value="bearer" label="Bearer token header" />
              <el-option value="header" label="Custom header with the token" />
              <el-option value="basic" label="Username and password (Basic)" />
            </el-select>
            <el-input v-if="form.config.auth === 'header'" v-model="form.config.auth_header" placeholder="Header name, e.g. X-API-Key" style="width:200px;margin-left:8px" />
          </el-form-item>
          <el-form-item label="Phone format">
            <el-select v-model="form.config.phone_format">
              <el-option value="e164plus" label="+251911223344" /><el-option value="e164" label="251911223344" />
              <el-option value="local" label="0911223344" /><el-option value="national" label="911223344" />
            </el-select>
          </el-form-item>
          <el-form-item label="Fields to send">
            <div v-for="(row, i) in form.config.params" :key="i" style="display:flex;gap:6px;margin-bottom:6px">
              <el-input v-model="row.name" placeholder="field name" style="width:40%" />
              <el-input v-model="row.value" placeholder="value, e.g. {phone}" />
              <el-button icon="el-icon-delete" @click="form.config.params.splice(i, 1)" />
            </div>
            <el-button type="text" @click="form.config.params.push({ name: '', value: '' })">+ Add field</el-button>
            <div style="color:#909399;font-size:12px">
              Values can use: <code v-for="p in data.provider_placeholders" :key="p">{{ ph(p) }} </code>.
              A field whose value is empty is left out.
            </div>
          </el-form-item>
          <el-form-item label="Success check">
            <el-input v-model="form.config.success_path" placeholder="reply field, e.g. acknowledge" style="width:46%" />
            <el-input v-model="form.config.success_value" placeholder="must equal, e.g. success" style="width:46%" />
            <div style="color:#909399;font-size:12px">Optional. If empty, an HTTP success counts, unless the reply says error or failed.</div>
          </el-form-item>

          <el-divider content-position="left">Test (sends one real SMS and saves nothing)</el-divider>
          <el-form-item label="Send test to">
            <el-input v-model="testPhone" placeholder="9XXXXXXXX or 7XXXXXXXX" style="width:220px"><template slot="prepend">+251</template></el-input>
            <el-button :loading="testing" :disabled="!form.id" @click="runTest">Send test</el-button>
            <div style="color:#909399;font-size:12px">Save your changes first. The test uses the saved settings.</div>
          </el-form-item>
          <el-alert v-if="testResult" :type="testResult.ok ? 'success' : 'error'" :closable="false" show-icon
                    :title="testResult.ok ? 'Provider accepted the message. Check that the phone received it.' : 'Failed'">
            <div style="word-break:break-all">{{ testResult.ok ? testResult.body : testResult.error }}</div>
          </el-alert>
        </el-form>
        <span slot="footer">
          <el-button @click="dialog = false">Close</el-button>
          <el-button type="primary" :loading="saving" @click="save">Save</el-button>
        </span>
      </el-dialog>
    </template>
  </div>
</template>

<script>
import AnnounceSettings from './components/AnnounceSettings'
import { smsSettings, addSmsProvider, saveSmsProvider, deleteSmsProvider, testSmsProvider, saveSmsTemplate } from '@/api/iqub'

const sample = {
  buyer_name: 'Abebe', ticket_number: 25, lottery_name: 'Weekly Iqub', round_no: 3, price: '100.00 ETB',
  reference: 'K7QX2MAB-25', agent_name: 'Agent One', prize: '50,000 ETB', rank: 1
}

export default {
  name: 'SmsSettings',
  components: { AnnounceSettings },
  data() {
    return {
      data: null, tab: 'providers', templates: [], dialog: false, saving: false, testing: false,
      form: { config: { params: [] }, has: {}}, secrets: {}, clear: [], testPhone: '', testResult: null
    }
  },
  created() { this.load() },
  methods: {
    async load() {
      this.data = await smsSettings()
      this.templates = this.data.templates.map(t => ({ ...t }))
    },
    edit(row) {
      this.form = JSON.parse(JSON.stringify(row))
      this.secrets = { token: '', username: '', password: '' }
      this.clear = []
      this.testResult = null
      this.dialog = true
    },
    async addProvider() {
      const answer = await this.$prompt('Name of the provider', 'Add provider', { inputPattern: /\S{2,}/, inputErrorMessage: 'Enter a name' }).catch(() => null)
      if (!answer) return
      const created = await addSmsProvider(answer.value)
      await this.load()
      this.edit(created)
    },
    async save() {
      this.saving = true
      try {
        const saved = await saveSmsProvider(this.form.id, {
          label: this.form.label, enabled: this.form.enabled, priority: this.form.priority,
          config: this.form.config, ...this.secrets, clear: this.clear
        })
        this.$message.success('Saved')
        await this.load()
        this.edit(saved)
      } finally {
        this.saving = false
      }
    },
    async remove(row) {
      const ok = await this.$confirm(`Delete ${row.label} and its saved keys?`, 'Delete', { type: 'warning' }).catch(() => false)
      if (!ok) return
      await deleteSmsProvider(row.id)
      this.load()
    },
    async runTest() {
      this.testing = true
      this.testResult = null
      try {
        this.testResult = await testSmsProvider(this.form.id, this.testPhone.replace(/\D/g, ''))
      } finally {
        this.testing = false
      }
    },
    async saveTemplate(t) {
      await saveSmsTemplate(t.key, { body: t.body, enabled: t.enabled })
      this.$message.success('Template saved')
    },
    ph(name) {
      return '{' + name + '}'
    },
    insert(template, name) {
      template.body += '{' + name + '}'
    },
    preview(body) {
      return body.replace(/\{(\w+)\}/g, (m, k) => (k in sample ? sample[k] : m))
    },
    smsInfo(text) {
      const unicode = /[^\x00-\x7F]/.test(text)
      const per = unicode ? 70 : 160
      return `${text.length} characters, about ${Math.ceil(text.length / per)} SMS part(s)${unicode ? ' (Amharic/Unicode: 70 per part)' : ''}`
    }
  }
}
</script>
