import { createApp } from 'vue'
import './styles/base.css'
import App from './App.vue'
import { router } from './router'
import { applyCachedTheme } from './theme'

applyCachedTheme()

createApp(App).use(router).mount('#app')
