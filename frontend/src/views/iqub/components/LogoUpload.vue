<template>
  <div class="logo-upload">
    <div class="preview">
      <img v-if="shown" :src="shown" alt="logo">
      <span v-else class="empty">🎟</span>
    </div>
    <div>
      <el-button size="small" @click="$refs.file.click()">{{ shown ? 'Change picture' : 'Choose picture' }}</el-button>
      <el-button v-if="shown" size="small" type="text" @click="remove">Remove</el-button>
      <div class="hint">{{ hint }}</div>
      <input ref="file" type="file" accept="image/png,image/jpeg,image/webp" hidden @change="pick">
    </div>
  </div>
</template>

<script>
export default {
  name: 'LogoUpload',
  props: {
    // current picture address (from the server) and the new picture chosen now (a data URL), '' = removed
    current: { type: String, default: '' },
    value: { type: String, default: undefined },
    hint: { type: String, default: 'Square picture works best. It is resized automatically.' }
  },
  computed: {
    shown() { return this.value === undefined ? this.current : this.value }
  },
  methods: {
    remove() { this.$emit('input', '') },
    pick(event) {
      const file = event.target.files && event.target.files[0]
      event.target.value = ''
      if (!file) return
      if (!/^image\/(png|jpeg|webp)$/.test(file.type)) return this.$message.error('Choose a PNG, JPG or WebP picture.')
      const reader = new FileReader()
      reader.onload = () => {
        const img = new Image()
        img.onload = () => {
          const size = 512
          const canvas = document.createElement('canvas')
          canvas.width = size
          canvas.height = size
          const ctx = canvas.getContext('2d')
          ctx.fillStyle = '#ffffff'
          ctx.fillRect(0, 0, size, size)
          const side = Math.min(img.width, img.height)
          ctx.drawImage(img, (img.width - side) / 2, (img.height - side) / 2, side, side, 0, 0, size, size)
          this.$emit('input', canvas.toDataURL('image/jpeg', 0.85))
        }
        img.onerror = () => this.$message.error('This picture cannot be read.')
        img.src = reader.result
      }
      reader.readAsDataURL(file)
    }
  }
}
</script>

<style scoped>
.logo-upload { display: flex; gap: 14px; align-items: center; }
.preview { width: 84px; height: 84px; border-radius: 16px; background: #f0f3f5; overflow: hidden; display: flex; align-items: center; justify-content: center; flex: none; }
.preview img { width: 100%; height: 100%; object-fit: cover; }
.empty { font-size: 34px; opacity: .5; }
.hint { color: #888; font-size: 12px; margin-top: 4px; }
</style>
