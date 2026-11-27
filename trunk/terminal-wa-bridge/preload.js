const { contextBridge, ipcRenderer } = require('electron');

contextBridge.exposeInMainWorld('bridge', {
  // Terminal
  onTerminalData: (callback) => ipcRenderer.on('terminal-data', (_e, data) => callback(data)),
  sendTerminalInput: (data) => ipcRenderer.send('terminal-input', data),
  sendTerminalResize: (cols, rows) => ipcRenderer.send('terminal-resize', { cols, rows }),

  // WhatsApp
  onWaQr: (callback) => ipcRenderer.on('wa-qr', (_e, qr) => callback(qr)),
  onWaStatus: (callback) => ipcRenderer.on('wa-status', (_e, status) => callback(status)),
  onWaMessage: (callback) => ipcRenderer.on('wa-message', (_e, msg) => callback(msg)),
  sendWaMessage: (text) => ipcRenderer.send('wa-send', text),
  injectToTerminal: (text) => ipcRenderer.send('wa-inject-terminal', text),
});
