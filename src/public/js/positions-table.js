const ELEMENT_NAME = 'positions-table';
const DEFAULT_API_BASE = '/api';
const DEFAULT_PER_PAGE = '10';
const DEFAULT_POLL_INTERVAL_MS = '5000';
const DEFAULT_REVERB_HOST = 'localhost';
const DEFAULT_REVERB_PORT = '8082';
const DEFAULT_REVERB_SCHEME = 'http';
const AUTH_PATH = '/broadcasting/auth';
const CHANNEL_PREFIX = 'private-accounts.';
const POSITION_UPDATED_EVENT = 'position.updated';
const STATUS_OPEN = 'open';
const STATUS_CLOSED = 'closed';
const EMPTY_CELL = '—';
const HEADER_ACCEPT = 'application/json';
const PUSHER_CONNECTION_ESTABLISHED = 'pusher:connection_established';
const PUSHER_SUBSCRIBE = 'pusher:subscribe';
const PUSHER_PING = 'pusher:ping';
const PUSHER_PONG = 'pusher:pong';
const PUSHER_ERROR = 'pusher:error';
const PUSHER_SUBSCRIPTION_SUCCEEDED = 'pusher_internal:subscription_succeeded';
const STATUS_CONNECTING = 'Connecting';
const STATUS_LIVE = 'Live';
const STATUS_POLLING = 'Polling';
const STATUS_IDLE = 'Idle';

const STYLE_TEXT = `
:host { display: block; font-family: sans-serif; color: #1b1b18; background: #fff; }
.status { margin: 0 0 0.75rem; font-size: 0.9rem; color: #444; }
table { border-collapse: collapse; width: 100%; }
th, td { border: 1px solid #d0d0d0; padding: 0.4rem 0.55rem; text-align: left; }
th { background: #f4f4f2; }
.empty { color: #555; }
.error { color: #9b1c1c; }
`;

const COLUMN_FIELDS = ['symbol', 'side', 'volume', 'open_price', 'comment'];

const SHELL_TEMPLATE = templateFromHtml(`
<style>${STYLE_TEXT}</style>
<p class="status" data-role="status"></p>
<p class="error" data-role="error" hidden></p>
<table>
    <thead>
        <tr>
            <th>Symbol</th>
            <th>Side</th>
            <th>Volume</th>
            <th>Open price</th>
            <th>Comment</th>
        </tr>
    </thead>
    <tbody data-role="rows"></tbody>
</table>
`);

const ROW_TEMPLATE = templateFromHtml(`
<tr>
    <td data-field="symbol"></td>
    <td data-field="side"></td>
    <td data-field="volume"></td>
    <td data-field="open_price"></td>
    <td data-field="comment"></td>
</tr>
`);

const EMPTY_ROW_TEMPLATE = templateFromHtml(`
<tr>
    <td class="empty" colspan="5">No open positions.</td>
</tr>
`);

function templateFromHtml(html) {
    const template = document.createElement('template');
    template.innerHTML = html;
    return template;
}

class PositionsTable extends HTMLElement {
    static get observedAttributes() {
        return [
            'account-id',
            'token',
            'symbol',
            'api-base',
            'per-page',
            'poll-interval-ms',
            'reverb-key',
            'reverb-host',
            'reverb-port',
            'reverb-scheme',
        ];
    }

    constructor() {
        super();
        this.attachShadow({ mode: 'open' });
        this._token = '';
        this._positions = new Map();
        this._socket = null;
        this._socketId = '';
        this._pollTimer = 0;
        this._reconnectTimer = 0;
        this._live = false;
        this._started = false;
        this._loadGeneration = 0;
        this._loading = false;
        this._pendingEvents = [];
    }

    get token() {
        return this._token !== '' ? this._token : (this.getAttribute('token') ?? '');
    }

    set token(value) {
        this._token = typeof value === 'string' ? value : '';
        if (this.isConnected) {
            this.restart();
        }
    }

    connectedCallback() {
        this.renderShell();
        this.restart();
    }

    disconnectedCallback() {
        this.stop();
    }

    attributeChangedCallback(name, oldValue, newValue) {
        if (!this.isConnected || oldValue === newValue) {
            return;
        }

        if (name === 'token' && typeof newValue === 'string') {
            this._token = newValue;
        }

        this.restart();
    }

    restart() {
        this.stop();
        this.renderShell();

        if (!this.canStart()) {
            this.setStatus(STATUS_IDLE);
            return;
        }

        this._started = true;
        this.setStatus(STATUS_CONNECTING);
        this.loadPositions().catch((error) => {
            this.showError(error instanceof Error ? error.message : 'Unable to load positions.');
        });
        this.connectSocket();
    }

    stop() {
        this._started = false;
        this._live = false;
        this._loadGeneration += 1;
        this._loading = false;
        this._pendingEvents = [];
        this.stopPolling();
        this.clearReconnect();
        this.closeSocket();
        this._positions = new Map();
    }

    canStart() {
        return this.accountId() !== '' && this.token !== '';
    }

    accountId() {
        const value = this.getAttribute('account-id') ?? '';
        return /^\d+$/.test(value) ? value : '';
    }

    apiBase() {
        return this.getAttribute('api-base') || DEFAULT_API_BASE;
    }

    perPage() {
        return this.getAttribute('per-page') || DEFAULT_PER_PAGE;
    }

    pollIntervalMs() {
        const raw = this.getAttribute('poll-interval-ms') || DEFAULT_POLL_INTERVAL_MS;
        const parsed = Number.parseInt(raw, 10);
        return Number.isFinite(parsed) && parsed > 0 ? parsed : Number.parseInt(DEFAULT_POLL_INTERVAL_MS, 10);
    }

    symbolFilter() {
        const symbol = this.getAttribute('symbol');
        return symbol === null || symbol === '' ? null : symbol;
    }

    // Walk every page so the table can show every open position.
    // This loop is here to save time: this slice has no paginator UI.
    async loadPositions() {
        // A newer load or stop() wins. Live events that arrive during the GET
        // are buffered, then replayed on top of the snapshot so they are not lost.
        const generation = ++this._loadGeneration;
        this._loading = true;
        const rows = [];
        let page = 1;
        let lastPage = 1;

        try {
            do {
                const payload = await this.fetchPage(page);
                if (generation !== this._loadGeneration) {
                    return;
                }

                const data = Array.isArray(payload.data) ? payload.data : [];
                for (const row of data) {
                    if (this.isOpenPosition(row)) {
                        rows.push(row);
                    }
                }

                const metaLastPage = payload.meta && typeof payload.meta.last_page === 'number'
                    ? payload.meta.last_page
                    : page;
                lastPage = metaLastPage;
                page += 1;
            } while (page <= lastPage);

            this._positions = new Map();
            for (const row of rows) {
                this._positions.set(String(row.id), row);
            }
            this.replayPendingEvents();
            this.renderRows();
        } catch (error) {
            if (generation === this._loadGeneration) {
                // Keep any live rows even if the snapshot failed.
                this.replayPendingEvents();
                this.renderRows();
            }
            throw error;
        }
    }

    replayPendingEvents() {
        const pending = this._pendingEvents;
        this._pendingEvents = [];
        this._loading = false;

        for (const data of pending) {
            this.applyPositionEvent(data, false);
        }
    }

    async fetchPage(page) {
        const url = new URL(
            `${this.apiBase()}/accounts/${this.accountId()}/positions`,
            window.location.origin,
        );
        url.searchParams.set('per_page', this.perPage());
        url.searchParams.set('page', String(page));

        const symbol = this.symbolFilter();
        if (symbol !== null) {
            url.searchParams.set('symbol', symbol);
        }

        const response = await fetch(url, {
            headers: {
                Accept: HEADER_ACCEPT,
                Authorization: `Bearer ${this.token}`,
            },
        });

        if (!response.ok) {
            throw new Error('Unable to load positions.');
        }

        return response.json();
    }

    connectSocket() {
        const key = this.getAttribute('reverb-key') ?? '';
        if (key === '') {
            this.startPolling();
            return;
        }

        const scheme = this.getAttribute('reverb-scheme') || DEFAULT_REVERB_SCHEME;
        const host = this.getAttribute('reverb-host') || DEFAULT_REVERB_HOST;
        const port = this.getAttribute('reverb-port') || DEFAULT_REVERB_PORT;
        const wsScheme = scheme === 'https' ? 'wss' : 'ws';
        const url = `${wsScheme}://${host}:${port}/app/${encodeURIComponent(key)}?protocol=7&client=js&version=1.0.0&flash=false`;

        let socket;
        try {
            socket = new WebSocket(url);
        } catch {
            this.startPolling();
            return;
        }

        this._socket = socket;

        socket.addEventListener('message', (event) => {
            this.handleSocketMessage(event.data);
        });
        socket.addEventListener('close', () => {
            if (this._socket === socket) {
                this.handleSocketDrop();
            }
        });
        socket.addEventListener('error', () => {
            if (this._socket === socket) {
                this.handleSocketDrop();
            }
        });
    }

    handleSocketMessage(raw) {
        let message;
        try {
            message = JSON.parse(String(raw));
        } catch {
            return;
        }

        if (message === null || typeof message !== 'object') {
            return;
        }

        const eventName = message.event;
        if (eventName === PUSHER_CONNECTION_ESTABLISHED) {
            this.handleConnectionEstablished(message.data);
            return;
        }

        if (eventName === PUSHER_PING) {
            this.sendSocket({ event: PUSHER_PONG, data: {} });
            return;
        }

        if (eventName === PUSHER_SUBSCRIPTION_SUCCEEDED) {
            this._live = true;
            this.stopPolling();
            this.setStatus(STATUS_LIVE);
            // The first GET can finish before the channel is ready. Refetch so a
            // trade that landed in that gap is not missing until the next event.
            this.loadPositions().catch((error) => {
                this.showError(error instanceof Error ? error.message : 'Unable to load positions.');
            });
            return;
        }

        if (eventName === PUSHER_ERROR) {
            this.handleSocketDrop();
            return;
        }

        if (eventName === POSITION_UPDATED_EVENT) {
            this.applyPositionEvent(message.data);
        }
    }

    handleConnectionEstablished(data) {
        const payload = this.parseData(data);
        if (payload === null || typeof payload.socket_id !== 'string') {
            this.handleSocketDrop();
            return;
        }

        this._socketId = payload.socket_id;
        this.subscribePrivateChannel().catch(() => {
            this.handleSocketDrop();
        });
    }

    async subscribePrivateChannel() {
        const channelName = CHANNEL_PREFIX + this.accountId();
        const response = await fetch(AUTH_PATH, {
            method: 'POST',
            headers: {
                Accept: HEADER_ACCEPT,
                Authorization: `Bearer ${this.token}`,
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                socket_id: this._socketId,
                channel_name: channelName,
            }),
        });

        if (!response.ok) {
            throw new Error('Unable to authorize the positions channel.');
        }

        const payload = await response.json();
        if (typeof payload.auth !== 'string' || payload.auth === '') {
            throw new Error('Unable to authorize the positions channel.');
        }

        this.sendSocket({
            event: PUSHER_SUBSCRIBE,
            data: {
                channel: channelName,
                auth: payload.auth,
            },
        });
    }

    applyPositionEvent(data, render = true) {
        // Hold live updates until the in-flight GET snapshot is applied.
        if (this._loading) {
            this._pendingEvents.push(data);
            return;
        }

        const row = this.parseData(data);
        if (row === null || !this.isPositionPayload(row)) {
            return;
        }

        const symbol = this.symbolFilter();
        if (symbol !== null && row.symbol !== symbol) {
            return;
        }

        const key = String(row.id);
        if (row.status === STATUS_CLOSED) {
            this._positions.delete(key);
            if (render) {
                this.renderRows();
            }
            return;
        }

        if (row.status === STATUS_OPEN) {
            this._positions.set(key, row);
            if (render) {
                this.renderRows();
            }
        }
    }

    handleSocketDrop() {
        if (!this._started) {
            return;
        }

        this._live = false;
        this.closeSocket();
        this.startPolling();
        this.scheduleReconnect();
    }

    scheduleReconnect() {
        this.clearReconnect();
        this._reconnectTimer = window.setTimeout(() => {
            if (!this._started || this._live) {
                return;
            }
            this.connectSocket();
        }, this.pollIntervalMs());
    }

    startPolling() {
        this.setStatus(STATUS_POLLING);
        if (this._pollTimer !== 0) {
            return;
        }

        this._pollTimer = window.setInterval(() => {
            this.loadPositions().catch((error) => {
                this.showError(error instanceof Error ? error.message : 'Unable to load positions.');
            });
        }, this.pollIntervalMs());
    }

    stopPolling() {
        if (this._pollTimer !== 0) {
            window.clearInterval(this._pollTimer);
            this._pollTimer = 0;
        }
    }

    clearReconnect() {
        if (this._reconnectTimer !== 0) {
            window.clearTimeout(this._reconnectTimer);
            this._reconnectTimer = 0;
        }
    }

    closeSocket() {
        if (this._socket !== null) {
            const socket = this._socket;
            this._socket = null;
            socket.close();
        }
        this._socketId = '';
    }

    sendSocket(payload) {
        if (this._socket !== null && this._socket.readyState === WebSocket.OPEN) {
            this._socket.send(JSON.stringify(payload));
        }
    }

    parseData(data) {
        if (typeof data === 'string') {
            try {
                const parsed = JSON.parse(data);
                return parsed !== null && typeof parsed === 'object' ? parsed : null;
            } catch {
                return null;
            }
        }

        return data !== null && typeof data === 'object' ? data : null;
    }

    isOpenPosition(row) {
        return this.isPositionPayload(row) && row.status === STATUS_OPEN;
    }

    isPositionPayload(row) {
        return row !== null
            && typeof row === 'object'
            && (typeof row.id === 'number' || typeof row.id === 'string')
            && typeof row.symbol === 'string'
            && typeof row.status === 'string';
    }

    renderShell() {
        const shadow = this.shadowRoot;
        if (shadow === null) {
            return;
        }

        shadow.replaceChildren(SHELL_TEMPLATE.content.cloneNode(true));
    }

    renderRows() {
        const shadow = this.shadowRoot;
        if (shadow === null) {
            return;
        }

        const tbody = shadow.querySelector('[data-role="rows"]');
        if (!(tbody instanceof HTMLElement)) {
            return;
        }

        tbody.replaceChildren();

        const rows = Array.from(this._positions.values()).sort((left, right) => {
            return Number(left.id) - Number(right.id);
        });

        if (rows.length === 0) {
            tbody.append(EMPTY_ROW_TEMPLATE.content.cloneNode(true));
            return;
        }

        for (const row of rows) {
            tbody.append(this.positionRow(row));
        }
    }

    positionRow(row) {
        const fragment = ROW_TEMPLATE.content.cloneNode(true);

        for (const field of COLUMN_FIELDS) {
            const cell = fragment.querySelector(`[data-field="${field}"]`);
            if (cell instanceof HTMLElement) {
                cell.textContent = this.cellText(row[field]);
            }
        }

        return fragment;
    }

    cellText(value) {
        return value === null || value === undefined || value === '' ? EMPTY_CELL : String(value);
    }

    setStatus(text) {
        const status = this.shadowRoot?.querySelector('[data-role="status"]');
        if (status instanceof HTMLElement) {
            status.textContent = text;
        }
    }

    showError(message) {
        const error = this.shadowRoot?.querySelector('[data-role="error"]');
        if (error instanceof HTMLElement) {
            error.hidden = false;
            error.textContent = message;
        }
    }
}

if (!customElements.get(ELEMENT_NAME)) {
    customElements.define(ELEMENT_NAME, PositionsTable);
}
