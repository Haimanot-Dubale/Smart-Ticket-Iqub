<template>
  <div v-loading="!form">
    <template v-if="form">
      <el-alert
        type="info" :closable="false" show-icon style="margin-bottom:12px"
        title="This is YOUR bot and YOUR channel: only your draw results are posted there. Automatic posting is possible for Telegram channels. Facebook and TikTok need a business-verified app to post automatically, so use the Announce button to get the link, text and picture for them."
      />
      <el-steps direction="vertical" :active="3" style="margin-bottom:12px">
        <el-step title="Create a bot" description="In Telegram open @BotFather, send /newbot, and copy the token it gives you." />
        <el-step title="Add the bot to your channel" description="Channel settings, Administrators, add the bot, and allow it to post messages." />
        <el-step title="Enter the details below" description="Channel is @yourchannel for a public channel, or the number that starts with -100 for a private one." />
      </el-steps>
      <el-form label-width="150px" size="small">
        <el-form-item label="Post automatically"><el-switch v-model="form.enabled" /></el-form-item>
        <el-form-item label="Bot token">
          <el-input v-model="token" type="password" show-password :placeholder="form.has_token ? 'Saved. Type to replace.' : 'Not set'" />
          <el-button v-if="form.has_token" type="text" @click="clearToken = true">remove saved token</el-button>
        </el-form-item>
        <el-form-item label="Channel"><el-input v-model="form.chat_id" placeholder="@mychannel or -1001234567890" /></el-form-item>
        <el-form-item label="What to post">
          <el-checkbox v-model="form.post_new">When I open a new lottery (with prizes and the booking link)</el-checkbox><br>
          <el-checkbox v-model="form.board">Live ticket board: one message with available 🟢, booked 🟡 and paid 🔴 numbers, edited automatically when tickets change</el-checkbox><br>
          <el-checkbox v-model="form.post_changes">A separate message for every ticket change (can be many; Telegram allows about 20 posts a minute)</el-checkbox>
        </el-form-item>
        <el-form-item label="Draw result message">
          <el-input v-model="form.template" type="textarea" :rows="6" maxlength="1500" show-word-limit />
          <div style="margin-top:6px">
            Insert:
            <el-button v-for="p in form.placeholders" :key="p" size="mini" @click="insert(p)">{{ ph(p) }}</el-button>
          </div>
        </el-form-item>
        <el-form-item>
          <el-button type="primary" :loading="saving" @click="save">Save</el-button>
          <el-button :loading="testing" :disabled="!form.has_token" @click="test">Send test post</el-button>
        </el-form-item>
        <el-alert v-if="result" :type="result.ok ? 'success' : 'error'" :closable="false" show-icon
                  :title="result.ok ? 'Posted. Check your channel.' : result.error" />
      </el-form>
    </template>
  </div>
</template>

<script>
import { announceSettings, saveAnnounceSettings, testAnnounce } from '@/api/iqub'

export default {
  name: 'AnnounceSettings',
  data() {
    return { form: null, token: '', clearToken: false, saving: false, testing: false, result: null }
  },
  async created() { this.form = await announceSettings() },
  methods: {
    ph(name) { return '{' + name + '}' },
    insert(name) { this.form.template += '{' + name + '}' },
    async save() {
      this.saving = true
      try {
        this.form = await saveAnnounceSettings({
          enabled: this.form.enabled, post_new: this.form.post_new, board: this.form.board, post_changes: this.form.post_changes, chat_id: this.form.chat_id, template: this.form.template,
          bot_token: this.token, clear_token: this.clearToken
        })
        this.token = ''
        this.clearToken = false
        this.$message.success('Saved')
      } finally {
        this.saving = false
      }
    },
    async test() {
      this.testing = true
      try {
        this.result = await testAnnounce()
      } finally {
        this.testing = false
      }
    }
  }
}
</script>
