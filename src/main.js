import { createApp } from 'vue'
import App from './App.vue'
import PublicTimeApp from './components/PublicTimeApp.vue'

const appEl = document.getElementById('ticky-crm-root')
if (appEl) {
    createApp(App).mount(appEl)
}

const publicTimeEl = document.getElementById('ticky-crm-public-time')
if (publicTimeEl) {
    createApp(PublicTimeApp).mount(publicTimeEl)
}
