import React from 'react'
import ReactDOM from 'react-dom/client'
import App from './app/App'
import { animateTabIcon } from './lib/tabIcon'
import './index.css'

animateTabIcon()

ReactDOM.createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <App />
  </React.StrictMode>,
)
