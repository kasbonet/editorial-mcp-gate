import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { readFile } from 'node:fs/promises';
import { Client, StreamableHTTPClientTransport } from '@modelcontextprotocol/client';
import { Client as LegacyClient } from '@modelcontextprotocol/sdk/client/index.js';
import { StreamableHTTPClientTransport as LegacyTransport } from '@modelcontextprotocol/sdk/client/streamableHttp.js';

const url = process.env.EMG_TEST_URL;
const fixtureDir = process.env.EMG_FIXTURES_DIR;
const fixture = JSON.parse(await readFile(fixtureDir + '/fixtures.json', 'utf8'));
const account = JSON.parse(await readFile(fixtureDir + '/admin.json', 'utf8'));
const cookies = new Map();
const modernVersion = '2026-07-28';

async function adminFetch(path, options = {}) {
    const headers = { ...options.headers, Cookie: [...cookies].map(([key, value]) => key + '=' + value).join('; ') };
    const response = await fetch(url + path, { ...options, headers, redirect: 'manual' });
    for (const header of response.headers.getSetCookie()) {
        const [pair] = header.split(';');
        const split = pair.indexOf('=');
        cookies.set(pair.slice(0, split), pair.slice(split + 1));
    }
    return response;
}

function adminPath(tab) {
    return '/wp-admin/admin.php?page=editorial-mcp-gate&tab=' + tab;
}

async function panel(tab) {
    const response = await adminFetch(adminPath(tab));
    assert.equal(response.status, 200);
    return response.text();
}

async function submit(tab, action, values, page) {
    const nonce = page.match(/name="_wpnonce" value="([^"]+)"/)?.[1];
    assert.ok(nonce, 'The WordPress form includes a nonce');
    const body = new URLSearchParams([['_wpnonce', nonce], ['emg_action', action], ...values]);
    const response = await adminFetch(adminPath(tab), { method: 'POST', body });
    assert.equal(response.status, 200);
    return response.text();
}

async function createToken(label, user, tools, write = false) {
    const page = await panel('connections');
    const values = [['emg_label', label], ['emg_user', user], ...tools.map(tool => ['emg_tools[]', tool])];
    if (write) values.push(['emg_write', 'yes']);
    const created = await submit('connections', 'create', values, page);
    const token = created.match(/id="emg-token"[^>]+value="(emg_\d+_[a-f0-9]{64})"/)?.[1];
    assert.ok(token, 'The WordPress admin issues a site token');
    assert.ok(!(await panel('connections')).includes(token), 'The token only appears on the issuance response');
    return token;
}

async function rpc(method, args, token, options = {}) {
    const body = {
        jsonrpc: '2.0',
        id: 1,
        method,
        params: {
            ...args,
            _meta: {
                'io.modelcontextprotocol/protocolVersion': modernVersion,
                'io.modelcontextprotocol/clientInfo': { name: 'integration-fixture', version: '1' },
                'io.modelcontextprotocol/clientCapabilities': {}
            }
        }
    };
    const headers = {
        'Content-Type': 'application/json',
        Accept: 'application/json, text/event-stream',
        'Mcp-Protocol-Version': modernVersion,
        'Mcp-Method': method,
        ...options.headers
    };
    if (token) headers.Authorization = 'Bearer ' + token;
    if (args.name && !('Mcp-Name' in headers)) headers['Mcp-Name'] = args.name;
    return fetch(options.endpoint || fixture.endpoint, { method: 'POST', headers, body: JSON.stringify(body) });
}

async function modern(token) {
    const client = new Client({ name: 'integration-fixture', version: '1' }, { versionNegotiation: { mode: 'auto' } });
    const transport = new StreamableHTTPClientTransport(new URL(fixture.endpoint), {
        requestInit: { headers: { Authorization: 'Bearer ' + token } }
    });
    await client.connect(transport);
    assert.equal(client.getProtocolEra(), 'modern');
    assert.ok(client.getDiscoverResult().supportedVersions.includes(modernVersion));
    return client;
}

await adminFetch('/wp-login.php');
const login = await adminFetch('/wp-login.php', {
    method: 'POST',
    body: new URLSearchParams({ log: account.user, pwd: account.password, testcookie: '1', 'wp-submit': 'Log In' })
});
assert.equal(login.status, 302, 'Real WordPress admin login succeeds');
const dashboard = await panel('dashboard');
assert.equal(dashboard.includes('Editorial MCP Gate'), true);
if (process.env.EMG_TEST_LOCALE === 'fa_IR') {
    assert.equal(dashboard.includes('پیشخوان'), true);
    assert.equal(/dir=[\x27\x22]rtl[\x27\x22]/.test(dashboard), true);
}

const editor = await createToken('Editorial test', fixture.recipient, [
    'wp_site_info', 'wp_site_health', 'wp_search_content', 'wp_get_content',
    'wp_create_draft', 'wp_update_draft', 'wp_list_terms', 'wp_save_term',
    'wp_list_media', 'wp_update_media_alt', 'fixture_redaction', 'fixture_deny'
], true);
let response = await rpc('ping', {}, null);
assert.equal(response.status, 401);
response = await rpc('ping', {}, editor, { headers: { Origin: 'https://other.invalid' } });
assert.equal(response.status, 403);
assert.equal(response.headers.get('access-control-allow-origin'), null);
response = await rpc('tools/call', { name: 'wp_site_info' }, editor, { headers: { 'Mcp-Name': 'wp_create_draft' } });
assert.equal(response.status, 400);
assert.equal((await response.json()).error.code, -32020);
assert.equal((await fetch(fixture.endpoint)).status, 405);

const client = await modern(editor);
assert.equal((await client.listTools()).tools.length, 12);
const call = (name, args = {}) => client.callTool({ name, arguments: args });
assert.equal((await call('wp_site_info')).structuredContent.multisite, !!fixture.second);
assert.deepEqual((await call('wp_site_health')).structuredContent.site_health, { good: 7, recommended: 1, critical: 0 });
const search = (await call('wp_search_content', { query: 'Editorial fixture' })).structuredContent.items;
assert.ok(search.some(item => item.id === fixture.published));
assert.ok(!search.some(item => item.id === fixture.protected));
const publicPage = await call('wp_get_content', { id: fixture.published });
assert.match(publicPage.structuredContent.text, /Public fixture/);
assert.ok(!JSON.stringify(publicPage).includes('test-fixture-secret'));
assert.equal((await call('wp_get_content', { id: fixture.private })).isError, true);
assert.equal((await call('wp_get_content', { id: fixture.protected })).isError, true);
assert.equal((await call('fixture_redaction')).structuredContent.api_key, undefined);
assert.equal((await call('fixture_deny')).structuredContent.reason, 'permission_denied');

const invalid = await call('wp_create_draft', { type: 'post', title: 'Invalid', status: 'publish' });
assert.equal(invalid.isError, true);
assert.equal(invalid.structuredContent.reason, 'invalid_arguments');
const draft = (await call('wp_create_draft', {
    type: 'page', title: 'Draft fixture', content: '<p>Allowed</p><script>window.fixture = true</script>'
})).structuredContent;
assert.equal(draft.status, 'draft');
const before = (await call('wp_get_content', { id: draft.id })).structuredContent;
assert.match(before.text, /Allowed/);
assert.ok(!before.text.includes('<script>'));

const queues = {};
queues.draft = (await call('wp_update_draft', { id: draft.id, revision: before.revision, title: 'Reviewed fixture' })).structuredContent;
assert.equal(queues.draft.status, 'approval_required');
assert.equal((await call('wp_get_content', { id: draft.id })).structuredContent.title, 'Draft fixture');

const oldTerms = (await call('wp_list_terms', { taxonomy: 'category' })).structuredContent.items;
assert.ok(oldTerms.some(term => term.id === fixture.category));
queues.term = (await call('wp_save_term', { taxonomy: 'category', id: fixture.category, name: 'Reviewed category' })).structuredContent;
queues.tag = (await call('wp_save_term', { taxonomy: 'post_tag', name: 'Reviewed tag' })).structuredContent;
assert.ok((await call('wp_list_media')).structuredContent.items.some(item => item.id === fixture.image));
queues.image = (await call('wp_update_media_alt', { id: fixture.image, alt: 'Reviewed image' })).structuredContent;
queues.reject = (await call('wp_save_term', { taxonomy: 'post_tag', name: 'Rejected tag' })).structuredContent;
for (const [name, queue] of Object.entries(queues)) {
    assert.equal(Number.isInteger(queue.request_id), true, name + ' approval: ' + queue.status + ' ' + (queue.reason || ''));
}

const noNonce = await adminFetch(adminPath('permissions'), {
    method: 'POST',
    body: new URLSearchParams({ emg_action: 'approve', emg_id: String(queues.draft.request_id) })
});
assert.equal(noNonce.status, 403);

const approvalPage = await panel('permissions');
for (const [key, queue] of Object.entries(queues)) {
    const page = await panel('permissions');
    const checked = await submit('permissions', key === 'reject' ? 'reject' : 'approve', [['emg_id', queue.request_id]], page);
    assert.equal(checked.includes('notice-success'), true, 'Admin review succeeds for ' + key);
}
const replay = await submit('permissions', 'approve', [['emg_id', queues.draft.request_id]], approvalPage);
assert.equal(replay.includes('notice-error'), true, 'An already consumed approval is unavailable');
const after = (await call('wp_get_content', { id: draft.id })).structuredContent;
assert.equal(after.title, 'Reviewed fixture');
assert.equal(after.status, 'draft');
assert.equal((await call('wp_update_draft', { id: draft.id, revision: before.revision, title: 'Stale fixture' })).isError, true);
assert.ok((await call('wp_list_terms', { taxonomy: 'category' })).structuredContent.items.some(term => term.name === 'Reviewed category'));
const tags = (await call('wp_list_terms', { taxonomy: 'post_tag' })).structuredContent.items;
assert.ok(tags.some(term => term.name === 'Reviewed tag'));
assert.ok(!tags.some(term => term.name === 'Rejected tag'));
assert.ok((await call('wp_list_media')).structuredContent.items.some(item => item.alt === 'Reviewed image'));
assert.ok(!(await panel('activity')).includes('Reviewed fixture'));
assert.ok(!(await panel('activity')).includes(editor));
await client.close();

const readonly = await modern(fixture.negativeToken);
assert.deepEqual((await readonly.listTools()).tools.map(tool => tool.name), ['wp_site_info']);
assert.equal((await readonly.callTool({ name: 'wp_create_draft', arguments: { type: 'post', title: 'Denied' } })).isError, true);
await readonly.close();

const owner = await modern(fixture.ownerToken);
assert.equal((await owner.callTool({ name: 'wp_get_content', arguments: { id: draft.id } })).isError, true);
assert.equal((await owner.callTool({ name: 'wp_get_content', arguments: { id: fixture.foreignDraft } })).isError, false);
await owner.close();

const low = await createToken('Low privilege fixture', fixture.subscriber, ['wp_create_draft', 'wp_site_info'], true);
const legacy = new LegacyClient({ name: 'legacy-fixture', version: '1' });
await legacy.connect(new LegacyTransport(new URL(fixture.endpoint), { requestInit: { headers: { Authorization: 'Bearer ' + low } } }));
assert.equal((await legacy.callTool({ name: 'wp_site_info', arguments: {} })).isError, false);
assert.equal((await legacy.callTool({ name: 'wp_create_draft', arguments: { type: 'post', title: 'Capability denied' } })).isError, true);
await legacy.close();

if (fixture.second) {
    assert.equal((await rpc('ping', {}, editor, { endpoint: fixture.secondEndpoint })).status, 401);
    response = await rpc('tools/call', { name: 'wp_site_info' }, fixture.secondToken, { endpoint: fixture.secondEndpoint });
    assert.equal(response.status, 200);
    assert.equal((await response.json()).result.structuredContent.name, 'Editorial Second');
    assert.equal((await rpc('ping', {}, fixture.secondToken)).status, 401);
}

const revoke = await submit('connections', 'revoke', [['emg_id', low.split('_')[1]]], await panel('connections'));
assert.equal(revoke.includes('notice-success'), true, 'Admin revokes the active token');
assert.equal((await rpc('ping', {}, low)).status, 401);

const throttleToken = await createToken('Quota fixture', fixture.subscriber, ['wp_site_info']);
execFileSync('php', [
    fileURLToPath(new URL('./provision.php', import.meta.url)),
    fixtureDir + '/wordpress', 'quota', throttleToken.split('_')[1]
], { stdio: 'inherit' });
const burst = await Promise.all(Array.from({ length: 5 }, () => rpc('ping', {}, throttleToken)));
assert.ok(burst.some(result => result.status === 200), 'Quota permits requests that fit');
assert.ok(burst.some(result => result.status === 429), 'The HTTP endpoint enforces the connection quota');
for (const result of burst.filter(result => result.status === 429)) {
    assert.match(result.headers.get('Retry-After'), /^\d+$/);
}
assert.equal((await rpc('ping', {}, fixture.negativeToken)).status, 200);
console.log('PASS: WordPress admin, modern and legacy SDKs, content and approvals, write scopes, capabilities, revocation and rate limiting' + (fixture.second ? ', Multisite isolation' : ''));
