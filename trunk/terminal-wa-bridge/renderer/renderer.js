/* global bridge */
import { Terminal } from '@xterm/xterm';
import { FitAddon } from '@xterm/addon-fit';
import QRCode from 'qrcode';

// --- Terminal Setup ---

const term = new Terminal({
  theme: {
    background: '#1e1e2e',
    foreground: '#cdd6f4',
    cursor: '#f5e0dc',
    selectionBackground: '#585b7066',
    black: '#45475a',
    red: '#f38ba8',
    green: '#a6e3a1',
    yellow: '#f9e2af',
    blue: '#89b4fa',
    magenta: '#cba6f7',
    cyan: '#94e2d5',
    white: '#bac2de',
    brightBlack: '#585b70',
    brightRed: '#f38ba8',
    brightGreen: '#a6e3a1',
    brightYellow: '#f9e2af',
    brightBlue: '#89b4fa',
    brightMagenta: '#cba6f7',
    brightCyan: '#94e2d5',
    brightWhite: '#a6adc8',
  },
  fontSize: 14,
  fontFamily: "'Cascadia Code', 'Fira Code', 'Consolas', monospace",
  cursorBlink: true,
  scrollback: 10000,
  allowProposedApi: true,
});

const fitAddon = new FitAddon();
term.loadAddon(fitAddon);

const termContainer = document.getElementById('terminal-container');
term.open(termContainer);
fitAddon.fit();

// Pipe terminal input to main process
term.onData((data) => bridge.sendTerminalInput(data));

// Receive terminal output from main process
bridge.onTerminalData((data) => term.write(data));

// Handle resize
const resizeObserver = new ResizeObserver(() => {
  fitAddon.fit();
  bridge.sendTerminalResize(term.cols, term.rows);
});
resizeObserver.observe(termContainer);

// --- Panel Resize Handle ---

const resizeHandle = document.getElementById('resize-handle');
const termPanel = document.getElementById('terminal-panel');
const waPanel = document.getElementById('wa-panel');

let isResizing = false;

resizeHandle.addEventListener('mousedown', (e) => {
  isResizing = true;
  resizeHandle.classList.add('dragging');
  e.preventDefault();
});

document.addEventListener('mousemove', (e) => {
  if (!isResizing) return;
  const appWidth = document.getElementById('app').offsetWidth;
  const newTermWidth = e.clientX;
  const minTerm = 300;
  const minWa = 260;

  if (newTermWidth >= minTerm && (appWidth - newTermWidth - 4) >= minWa) {
    termPanel.style.flex = 'none';
    termPanel.style.width = newTermWidth + 'px';
    waPanel.style.flex = '1';
  }
});

document.addEventListener('mouseup', () => {
  if (isResizing) {
    isResizing = false;
    resizeHandle.classList.remove('dragging');
    fitAddon.fit();
    bridge.sendTerminalResize(term.cols, term.rows);
  }
});

// --- WhatsApp QR Code ---

const qrContainer = document.getElementById('wa-qr-container');
const qrCanvas = document.getElementById('wa-qr-canvas');
const waChat = document.getElementById('wa-chat');
const waMessages = document.getElementById('wa-messages');
const statusDot = document.getElementById('wa-status-dot');
const statusText = document.getElementById('wa-status-text');

bridge.onWaQr((qrString) => {
  qrContainer.classList.remove('hidden');
  waChat.classList.remove('active');

  statusDot.className = 'status-dot connecting';
  statusText.textContent = 'Scan QR code…';

  QRCode.toCanvas(qrCanvas, qrString, {
    width: 240,
    margin: 1,
    color: { dark: '#000', light: '#fff' },
  });
});

// --- WhatsApp Status ---

bridge.onWaStatus((status) => {
  if (status.connected) {
    statusDot.className = 'status-dot connected';
    statusText.textContent = `Connected (${status.number})`;
    qrContainer.classList.add('hidden');
    waChat.classList.add('active');
    addSystemMessage('Connected to WhatsApp');
  } else if (status.authenticated) {
    statusDot.className = 'status-dot connecting';
    statusText.textContent = 'Authenticated, loading…';
  } else {
    statusDot.className = 'status-dot disconnected';
    statusText.textContent = status.error || 'Disconnected';
    if (status.error) addSystemMessage(status.error);
  }
});

// --- WhatsApp Messages ---

const autoInjectToggle = document.getElementById('auto-inject-toggle');

bridge.onWaMessage((msg) => {
  addChatMessage(msg.body, msg.fromMe ? 'sent' : 'received', msg.timestamp);

  // Auto-inject into terminal if enabled and message is from phone (not fromMe means sent from phone)
  if (!msg.fromMe && autoInjectToggle.checked) {
    bridge.injectToTerminal(msg.body);
    addSystemMessage(`Injected into terminal: ${msg.body}`);
  }
});

function addChatMessage(text, type, timestamp) {
  const el = document.createElement('div');
  el.className = `wa-msg ${type}`;

  const body = document.createElement('span');
  body.textContent = text;
  el.appendChild(body);

  if (timestamp) {
    const time = document.createElement('span');
    time.className = 'msg-time';
    const d = new Date(timestamp * 1000);
    time.textContent = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    el.appendChild(time);
  }

  waMessages.appendChild(el);
  waMessages.scrollTop = waMessages.scrollHeight;
}

function addSystemMessage(text) {
  const el = document.createElement('div');
  el.className = 'wa-msg system';
  el.textContent = text;
  waMessages.appendChild(el);
  waMessages.scrollTop = waMessages.scrollHeight;
}

// --- Input Bar ---

const waInput = document.getElementById('wa-input');
const waSendBtn = document.getElementById('wa-send-btn');
const waInjectBtn = document.getElementById('wa-inject-btn');

function sendWaMessage() {
  const text = waInput.value.trim();
  if (!text) return;
  bridge.sendWaMessage(text);
  addChatMessage(text, 'sent');
  waInput.value = '';
}

function injectToTerminal() {
  const text = waInput.value.trim();
  if (!text) return;
  bridge.injectToTerminal(text);
  addSystemMessage(`Injected: ${text}`);
  waInput.value = '';
}

waSendBtn.addEventListener('click', sendWaMessage);
waInjectBtn.addEventListener('click', injectToTerminal);

waInput.addEventListener('keydown', (e) => {
  if (e.key === 'Enter' && !e.shiftKey) {
    e.preventDefault();
    if (e.ctrlKey) {
      injectToTerminal();
    } else {
      sendWaMessage();
    }
  }
});

// Focus terminal by default
term.focus();
