import { mount } from 'svelte'
import App from './App.svelte'
import './app.css'

const target = document.getElementById('modxnotes-app')!

// The manager is an Ext.Viewport: only the body of its central panel scrolls, and ExtJS builds it next to
// our node after the page markup. Moved into that body, the page scrolls like the pages of MODX.
window.Ext?.onReady(() => {
  const body = window.Ext?.getCmp('modx-content')?.body?.dom
  if (body && !body.contains(target)) {
    body.appendChild(target)
  }
})

export default mount(App, { target })
