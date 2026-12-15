<template>
  <el-dialog title="Announce the winners" :visible.sync="visible" width="620px" append-to-body>
    <template v-if="lottery">
      <el-alert
        type="info" :closable="false" show-icon style="margin-bottom:12px"
        title="Winner names and phone numbers are partly hidden (for example Ab*** and +25191****44)."
      />
      <p><b>Public results page</b> (anyone can open it, no login)</p>
      <el-input :value="link" readonly>
        <el-button slot="append" @click="copy(link)">Copy link</el-button>
      </el-input>

      <p><b>Message to post</b></p>
      <el-input v-model="text" type="textarea" :rows="8" />
      <div style="margin:8px 0">
        <el-button size="small" type="primary" @click="copy(text)">Copy message</el-button>
        <el-button size="small" @click="open(urls.telegram)">Share on Telegram</el-button>
        <el-button size="small" @click="open(urls.facebook)">Share on Facebook</el-button>
        <el-button size="small" @click="open(urls.whatsapp)">Share on WhatsApp</el-button>
      </div>

      <p><b>Picture for TikTok, Facebook, Instagram or a Telegram story</b></p>
      <el-button size="small" icon="el-icon-picture" @click="download">Download result picture</el-button>

      <p><b>Telegram channel</b></p>
      <el-button size="small" icon="el-icon-s-promotion" :loading="posting" @click="postChannel">Post to the Telegram channel now</el-button>
      <span style="color:#909399;font-size:12px"> (works when the super admin has set it up; it posts automatically when a draw completes)</span>
    </template>
    <span slot="footer"><el-button @click="visible = false">Close</el-button></span>
  </el-dialog>
</template>

<script>
import { announceText, resultsLink, shareUrls, drawCard } from '@/utils/announce'
import { postAnnouncement } from '@/api/iqub'

export default {
  name: 'AnnounceDialog',
  data() {
    return { visible: false, lottery: null, text: '', posting: false }
  },
  computed: {
    link() { return this.lottery ? resultsLink(this.lottery) : '' },
    urls() { return this.lottery ? shareUrls(this.lottery) : {}}
  },
  methods: {
    open(lottery) {
      if (typeof lottery === 'string') return window.open(lottery, '_blank', 'noopener')
      this.lottery = lottery
      this.text = announceText(lottery)
      this.visible = true
    },
    async copy(value) {
      try {
        await navigator.clipboard.writeText(value)
        this.$message.success('Copied')
      } catch (e) {
        this.$message.error('Could not copy. Select the text and copy it by hand.')
      }
    },
    async download() {
      const blob = await drawCard(this.lottery)
      const a = document.createElement('a')
      a.href = URL.createObjectURL(blob)
      a.download = 'result-' + this.lottery.public_code + '.png'
      a.click()
      URL.revokeObjectURL(a.href)
    },
    async postChannel() {
      this.posting = true
      try {
        await postAnnouncement(this.lottery.id)
        this.$message.success('Sent to the Telegram channel. It can take a few seconds.')
      } finally {
        this.posting = false
      }
    }
  }
}
</script>
