import { mount } from 'svelte'
import '@fontsource-variable/bricolage-grotesque/standard.css'
import '@fontsource-variable/fraunces/standard-italic.css'
import '@fontsource-variable/dm-sans'
import './style.css'
import App from './App.svelte'

mount(App, { target: document.getElementById('app')! })
