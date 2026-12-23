// Load test with k6. Run it only against a copy of the database: it uploads files and sends messages.
//   k6 run -e BASE_URL=http://localhost:8060 -e PASSWORD=... tests/Performance/load.js
import http from 'k6/http';
import { check, sleep } from 'k6';

const base = __ENV.BASE_URL || 'http://localhost:8060';
const manifest = open('../../data/office-a-manifest.csv', 'b');

const pages = {
    entry: ['/', '/imports', '/flights', 'LIST', 'RECORD', '/audit', '/decisions', '/notices', '/messages', '/change-requests'],
    operations: ['/', '/imports', 'LIST', 'RECORD', '/centers/1', '/centers/2', '/flights', '/flights/NHO-G1', '/disputes', '/audit', '/decisions', '/messages'],
    admin: ['/', '/users', '/decisions', '/messages'],
};
const people = [
    ['de-eyad-1', 'entry'], ['sp-eyad-1', 'entry'], ['de-elyas-2', 'entry'], ['sp-elyas-2', 'entry'],
    ['de-omar-3', 'entry'], ['sp-omar-3', 'entry'], ['op-demo', 'operations'], ['ad-demo', 'admin'],
];

const names = ['dashboard', 'imports', 'list', 'record', 'audit', 'decisions', 'notices', 'messages', 'change-requests', 'center', 'disputes', 'users', 'flights', 'unread', 'login', 'upload'];
export const options = {
    noCookiesReset: true, // each virtual user stays logged in
    scenarios: {
        normal: { executor: 'constant-vus', vus: 20, duration: '25s', exec: 'browse', gracefulStop: '5s' },
        stress: { executor: 'constant-vus', vus: 60, duration: '20s', startTime: '31s', exec: 'browse', gracefulStop: '8s' },
        uploads: { executor: 'per-vu-iterations', vus: 1, iterations: 4, maxDuration: '50s', startTime: '4s', exec: 'upload' },
    },
    thresholds: Object.assign(
        { 'http_req_failed{scenario:normal}': ['rate<0.01'], 'http_req_failed{scenario:stress}': ['rate<0.01'], 'checks': ['rate>0.99'],
            'http_req_duration{scenario:normal}': ['p(95)<800'], 'http_req_duration{scenario:stress}': ['p(95)<3000'],
            'http_reqs{scenario:normal}': ['count>0'], 'http_reqs{scenario:stress}': ['count>0'] },
        Object.fromEntries(names.map((name) => [`http_req_duration{page:${name}}`, ['p(95)<5000']])),
    ),
    summaryTrendStats: ['avg', 'med', 'p(95)', 'max'],
};

const token = (page) => page.html().find('input[name=_token]').first().attr('value');
const nameOf = (path) => path === '/' ? 'dashboard' : path.startsWith('/centers') ? 'center' : path.startsWith('/imports/') ? 'list' : path.startsWith('/records') ? 'record' : path.startsWith('/flights') ? 'flights' : path.slice(1);

function login(username) {
    const form = http.get(`${base}/login`, { tags: { page: 'login-form' } });
    const response = http.post(`${base}/login`, { _token: token(form), username, password: __ENV.PASSWORD }, { tags: { page: 'login' } });
    check(response, { 'logged in': (r) => r.status === 200 && !r.url.endsWith('/login') });
}

function visit(path) {
    const response = http.get(base + path, { tags: { page: nameOf(path) } });
    check(response, { 'page opened': (r) => r.status === 200 && !r.url.endsWith('/login') });

    return response;
}

const state = {};

export function browse() {
    const [username, role] = people[(__VU - 1) % people.length];

    if (!state.ready) {
        login(username);
        state.ready = true;
        const list = role !== 'admin' && visit('/imports').body.match(/\/imports\/\d+/);
        state.LIST = list ? list[0] : '/';
        const record = list && visit(state.LIST).body.match(/\/records\/\d+/);
        state.RECORD = record ? record[0] : '/';
    }
    const path = pages[role][Math.floor(Math.random() * pages[role].length)];
    visit(state[path] || path);

    if (Math.random() < 0.2) {
        check(http.get(`${base}/notices/unread`, { tags: { page: 'unread' } }), { 'counts answered': (r) => r.status === 200 });
    }
    sleep(0.5 + Math.random());
}

export function upload() {
    if (!state.ready) {
        login('de-eyad-1');
        state.ready = true;
    }
    const form = visit('/imports');
    const bytes = new Uint8Array(manifest);
    const changed = new Uint8Array(bytes.length + __ITER + 1).fill(10); // extra empty lines, so it counts as a new file
    changed.set(bytes);
    const response = http.post(`${base}/imports`, { _token: token(form), replace: '1', file: http.file(changed.buffer, 'office-a-manifest.csv') }, { tags: { page: 'upload' } });
    check(response, { 'file imported': (r) => r.status === 200 && /\/imports\/\d+$/.test(r.url) });
    sleep(6);
}
