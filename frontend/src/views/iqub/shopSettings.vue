<template>
  <div class="app-container" style="max-width:720px">
    <el-card v-if="form" shadow="never" style="margin-bottom:16px">
      <div slot="header"><b>Your customer page link</b></div>
      <el-input :value="form.shop_url" readonly>
        <el-button slot="append" @click="copy(form.shop_url)">Copy</el-button>
      </el-input>
      <div style="margin-top:10px">
        <el-button size="small" @click="open(form.shop_url)">Open page</el-button>
        <el-button size="small" @click="open(telegram)">Share on Telegram</el-button>
        <el-button size="small" @click="open(whatsapp)">Share on WhatsApp</el-button>
      </div>
      <p class="muted">Customers see only YOUR active lotteries, tickets and winners. Post this link on Facebook, TikTok, Telegram or print it.</p>
    </el-card>

    <el-form v-if="form" label-position="top" :model="form">
      <el-card shadow="never" style="margin-bottom:16px">
        <div slot="header"><b>Payment details shown to customers after booking</b></div>
        <el-form-item label="Telebirr number (receives money)">
          <el-input v-model="form.telebirr_phone" placeholder="9XXXXXXXX or 7XXXXXXXX"><template slot="prepend">+251</template></el-input>
        </el-form-item>
        <el-form-item label="Commercial Bank of Ethiopia (CBE) account number"><el-input v-model="form.cbe_account" inputmode="numeric" /></el-form-item>
        <el-form-item label="Account holder name"><el-input v-model="form.account_holder" /></el-form-item>
        <el-row :gutter="10">
          <el-col :span="10"><el-form-item label="Other bank (optional)"><el-input v-model="form.other_bank_name" placeholder="Awash, Dashen..." /></el-form-item></el-col>
          <el-col :span="14"><el-form-item label="Other bank account"><el-input v-model="form.other_bank_account" /></el-form-item></el-col>
        </el-row>
      </el-card>

      <el-card shadow="never" style="margin-bottom:16px">
        <div slot="header"><b>Page settings</b></div>
        <el-form-item label="Your logo (shown at the top of your customer page)">
          <logo-upload v-model="form.shop_logo" :current="form.has_logo ? '/api/public/shop/' + form.agent_code + '/logo?v=' + stamp : ''" />
        </el-form-item>
        <el-form-item label="Shop code (part of your link)">
          <el-input v-model="form.agent_code" maxlength="10" style="max-width:200px" />
          <div class="muted">Changing the code breaks links you already shared.</div>
        </el-form-item>
        <el-form-item label="Welcome message (optional)"><el-input v-model="form.shop_message" type="textarea" :rows="2" maxlength="300" show-word-limit /></el-form-item>
        <el-form-item label="Minutes a customer has to pay before the tickets are released">
          <el-input-number v-model="form.booking_hold_minutes" :min="10" :max="1440" :step="10" />
        </el-form-item>
        <el-form-item><el-switch v-model="form.shop_enabled" active-text="Customer page is OPEN" inactive-text="Closed" /></el-form-item>
        <el-form-item><el-switch v-model="form.notify_sms" active-text="Send me an SMS for every new booking (costs SMS credit)" /></el-form-item>
      </el-card>

      <el-button type="primary" :loading="busy" @click="save">Save</el-button>
    </el-form>

    <el-card v-if="form" shadow="never" style="margin-top:20px">
      <div slot="header"><b>My Telegram channel (winners are posted here automatically)</b></div>
      <announce-settings />
    </el-card>
  </div>
</template>

<script>
import { shopSettings, saveShopSettings } from '@/api/iqub'
import AnnounceSettings from './components/AnnounceSettings'
import LogoUpload from './components/LogoUpload'

export default {
  name: 'ShopSettings',
  components: { AnnounceSettings, LogoUpload },
  data() { return { form: null, busy: false, stamp: Date.now() }},
  computed: {
    text() { return encodeURIComponent('Buy your ticket online: ' + this.form.shop_url) },
    telegram() { return 'https://t.me/share/url?url=' + encodeURIComponent(this.form.shop_url) + '&text=' + encodeURIComponent('Buy your ticket online') },
    whatsapp() { return 'https://wa.me/?text=' + this.text }
  },
  async created() {
    const data = await shopSettings()
    this.form = { ...data, telebirr_phone: (data.telebirr_phone || '').replace('+251', '') }
  },
  methods: {
    open(url) { window.open(url, '_blank', 'noopener') },
    copy(text) {
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(() => this.$message.success('Copied'), () => {})
    },
    async save() {
      this.busy = true
      try {
        const data = await saveShopSettings(this.form)
        this.form = { ...data, telebirr_phone: (data.telebirr_phone || '').replace('+251', '') }
        this.stamp = Date.now()
        this.$message.success('Saved')
      } finally { this.busy = false }
    }
  }
}
</script>

<style scoped>
.muted { color: #888; font-size: 12px; line-height: 1.4; }
</style>
