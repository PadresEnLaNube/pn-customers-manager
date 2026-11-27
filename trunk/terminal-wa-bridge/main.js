const { app, BrowserWindow, ipcMain, Tray, Menu, nativeImage } = require('electron');
const path = require('path');
const os = require('os');
const fs = require('fs');
const pty = require('node-pty');
const { Client, LocalAuth } = require('whatsapp-web.js');

let mainWindow = null;
let tray = null;
let ptyProcess = null;
let waClient = null;
let ownChatId = null;
let rendererReady = false;

// Terminal output buffer for batched WhatsApp forwarding
let outputBuffer = '';
let forwardingInterval = null;
const BATCH_INTERVAL_MS = 5000;
const WA_MSG_LIMIT = 4096;

// Session data directory
const sessionDir = path.join(os.homedir(), '.terminal-wa-bridge');
if (!fs.existsSync(sessionDir)) {
  fs.mkdirSync(sessionDir, { recursive: true });
}

// Safe IPC send — guards against destroyed windows and unready renderers
function sendToRenderer(channel, data) {
  try {
    if (mainWindow && !mainWindow.isDestroyed() && rendererReady) {
      mainWindow.webContents.send(channel, data);
    }
  } catch (_) { /* window disposed during send */ }
}

// --- Electron Window ---

function createWindow() {
  mainWindow = new BrowserWindow({
    width: 1400,
    height: 850,
    minWidth: 900,
    minHeight: 500,
    title: 'Terminal \u2194 WhatsApp Bridge',
    backgroundColor: '#1e1e2e',
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      nodeIntegration: false,
    },
  });

  mainWindow.loadFile(path.join(__dirname, 'renderer', 'index.html'));

  mainWindow.webContents.on('did-finish-load', () => {
    rendererReady = true;
  });

  mainWindow.on('close', (e) => {
    if (tray) {
      e.preventDefault();
      mainWindow.hide();
    }
  });

  mainWindow.on('closed', () => {
    rendererReady = false;
    mainWindow = null;
  });
}

// --- Tray Icon ---

function createTray() {
  const iconPath = path.join(__dirname, 'assets', 'icon.png');
  let icon;
  if (fs.existsSync(iconPath)) {
    icon = nativeImage.createFromPath(iconPath);
  } else {
    // Fallback: create a simple 16x16 green icon
    icon = nativeImage.createFromBuffer(
      Buffer.from('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAYAAAAf8/9hAAAAMklEQVQ4T2Nk+M/wn4EIwMjIyMBEjGqwGqIMABkCcwVRBoBeQZQBYNcQ5QXCIYB/FAC6pBARAVFzRwAAAABJRU5ErkJggg==', 'base64'),
      { width: 16, height: 16 }
    );
  }

  tray = new Tray(icon);
  tray.setToolTip('Terminal \u2194 WhatsApp Bridge');
  tray.setContextMenu(Menu.buildFromTemplate([
    { label: 'Show', click: () => { if (mainWindow) mainWindow.show(); else createWindow(); } },
    { type: 'separator' },
    { label: 'Quit', click: () => { tray = null; app.quit(); } },
  ]));
  tray.on('click', () => { if (mainWindow) mainWindow.show(); else createWindow(); });
}

// --- node-pty (Terminal Backend) ---

function spawnShell() {
  const shell = os.platform() === 'win32' ? 'powershell.exe' : (process.env.SHELL || '/bin/bash');

  ptyProcess = pty.spawn(shell, [], {
    name: 'xterm-256color',
    cols: 120,
    rows: 30,
    cwd: os.homedir(),
    env: { ...process.env, TERM: 'xterm-256color' },
  });

  ptyProcess.onData((data) => {
    sendToRenderer('terminal-data', data);
    // Accumulate output for WhatsApp forwarding
    outputBuffer += data;
  });

  ptyProcess.onExit(({ exitCode }) => {
    sendToRenderer('terminal-data', `\r\n[Process exited with code ${exitCode}]\r\n`);
  });
}

// --- IPC handlers for terminal ---

ipcMain.on('terminal-input', (_event, data) => {
  if (ptyProcess) ptyProcess.write(data);
});

ipcMain.on('terminal-resize', (_event, { cols, rows }) => {
  if (ptyProcess) {
    try { ptyProcess.resize(cols, rows); } catch (_) { /* ignore resize errors */ }
  }
});

// --- whatsapp-web.js ---

function initWhatsApp() {
  waClient = new Client({
    authStrategy: new LocalAuth({ dataPath: sessionDir }),
    puppeteer: {
      headless: true,
      args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-gpu'],
    },
  });

  waClient.on('qr', (qr) => {
    sendToRenderer('wa-qr', qr);
  });

  waClient.on('ready', async () => {
    const info = waClient.info;
    ownChatId = info.wid._serialized;
    sendToRenderer('wa-status', { connected: true, number: info.wid.user });
    startForwarding();
  });

  waClient.on('authenticated', () => {
    sendToRenderer('wa-status', { authenticated: true });
  });

  waClient.on('auth_failure', (msg) => {
    sendToRenderer('wa-status', { connected: false, error: `Auth failed: ${msg}` });
  });

  waClient.on('disconnected', (reason) => {
    stopForwarding();
    sendToRenderer('wa-status', { connected: false, error: `Disconnected: ${reason}` });
  });

  // Listen for incoming messages from own number (self-chat replies)
  waClient.on('message', (msg) => {
    if (msg.fromMe || msg.from === ownChatId) {
      sendToRenderer('wa-message', {
        body: msg.body,
        fromMe: msg.fromMe,
        timestamp: msg.timestamp,
      });
    }
  });

  waClient.initialize().catch((err) => {
    console.error('WhatsApp init error:', err);
    sendToRenderer('wa-status', { connected: false, error: err.message });
  });
}

// --- Terminal Output → WhatsApp Forwarding ---

async function stripAnsi(text) {
  const { default: stripAnsiLib } = await import('strip-ansi');
  return stripAnsiLib(text);
}

function startForwarding() {
  if (forwardingInterval) return;

  forwardingInterval = setInterval(async () => {
    if (!outputBuffer.trim() || !waClient || !ownChatId) return;

    const raw = outputBuffer;
    outputBuffer = '';

    try {
      let text = await stripAnsi(raw);
      const cleaned = text.replace(/[\r\n]+/g, '\n').trim();
      if (!cleaned || cleaned.length < 3) return;

      const truncated = cleaned.length > WA_MSG_LIMIT
        ? cleaned.substring(0, WA_MSG_LIMIT - 20) + '\n\u2026[truncated]'
        : cleaned;

      await waClient.sendMessage(ownChatId, truncated);
    } catch (err) {
      console.error('WA send error:', err.message);
    }
  }, BATCH_INTERVAL_MS);
}

function stopForwarding() {
  if (forwardingInterval) {
    clearInterval(forwardingInterval);
    forwardingInterval = null;
  }
}

// --- IPC handlers for WhatsApp ---

ipcMain.on('wa-send', async (_event, text) => {
  if (waClient && ownChatId) {
    try {
      await waClient.sendMessage(ownChatId, text);
    } catch (err) {
      console.error('WA send error:', err.message);
    }
  }
});

ipcMain.on('wa-inject-terminal', (_event, text) => {
  if (ptyProcess) {
    ptyProcess.write(text + '\n');
  }
});

// --- App Lifecycle ---

app.whenReady().then(() => {
  createWindow();
  createTray();
  spawnShell();
  initWhatsApp();
});

app.on('window-all-closed', () => {
  if (process.platform !== 'darwin') app.quit();
});

app.on('activate', () => {
  if (BrowserWindow.getAllWindows().length === 0) createWindow();
});

app.on('before-quit', () => {
  tray = null;
  stopForwarding();
  if (ptyProcess) ptyProcess.kill();
  if (waClient) waClient.destroy();
});
