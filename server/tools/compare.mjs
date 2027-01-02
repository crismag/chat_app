/*
 * Sends the same requests to the Node API and the PHP API and reports every
 * answer that differs. Run it against two empty test databases, never a live
 * one: it registers accounts.
 *
 *   node server/tools/compare.mjs http://127.0.0.1:8001 http://127.0.0.1:8002
 *
 * Ids, times, tokens and guest names are different by nature, so they are
 * replaced by a label before comparing. The label follows the value, so an id
 * that should have stayed the same and did not still shows up.
 */
import { writeFileSync } from 'node:fs';

/* The third is where to leave the cookies Node gave out, for compare-copy.mjs. */
const [nodeUrl, phpUrl, cookiesFile] = process.argv.slice(2);
if (!nodeUrl || !phpUrl) throw new Error('Usage: compare.mjs <node url> <php url>');

const run = Date.now().toString(36);

class Side {
  constructor(base) {
    this.base = base;
    this.jars = new Map();
    this.labels = new Map();
    this.saved = new Map();
  }

  label(kind, value) {
    const key = `${kind}:${value}`;
    if (!this.labels.has(key)) this.labels.set(key, `<${kind} ${this.labels.size + 1}>`);
    return this.labels.get(key);
  }

  normalise(text) {
    return text
      .replace(/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/g, (id) => this.label('id', id))
      .replace(/\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z/g, '<time>')
      .replace(/"guestName":"[A-Za-z]+-\d+"/g, (name) => this.label('guest', name));
  }

  async send(step) {
    const jar = this.jars.get(step.as) ?? new Map();
    this.jars.set(step.as, jar);
    const headers = { ...(step.headers ?? {}) };
    if (jar.size) headers.Cookie = [...jar].map(([k, v]) => `${k}=${v}`).join('; ');
    if (step.body !== undefined) headers['Content-Type'] = 'application/json';
    const response = await fetch(this.base + step.path.replace(/\{(\w+)\}/g, (_, name) => this.saved.get(name)), {
      method: step.method,
      headers,
      body: step.body === undefined ? undefined : typeof step.body === 'string' ? step.body : JSON.stringify(step.body),
    });
    const cookies = response.headers.getSetCookie().map((line) => {
      const [pair, ...attributes] = line.split('; ');
      const [name, value] = pair.split('=');
      const gone = attributes.includes('Max-Age=0');
      if (gone) jar.delete(name);
      else jar.set(name, value);
      return gone ? `${name} removed` : `${name}; ${attributes.sort().join('; ')}`;
    });
    const text = await response.text();
    if (step.save) this.saved.set(step.save, JSON.parse(text).id);
    return {
      status: response.status,
      type: text && (response.headers.get('content-type') ?? '').split(';')[0],
      cors: response.headers.get('access-control-allow-origin'),
      retry: response.headers.has('retry-after'),
      file: response.headers.get('content-disposition'),
      cookies: cookies.sort(),
      body: this.normalise(text),
    };
  }
}

const email = (name) => `${name}-${run}@example.test`;
const password = 'secret12';
const post = (as, path, body, headers) => ({ as, method: 'POST', path, body, headers });
const get = (as, path, headers) => ({ as, method: 'GET', path, headers });

const patch = (as, path, body) => ({ as, method: 'PATCH', path, body });
const remove = (as, path) => ({ as, method: 'DELETE', path });
/* `{name}` in a path is the id a side answered when the step saved as `name` ran. */
const save = (name, step) => ({ ...step, save: name });
const long = (length) => 'x'.repeat(length);
const verse = 'John 3:16 (NIV) — For God so loved the world';

const writing = [
  get('visitor', '/api/conversations'),
  post('visitor', '/api/conversations', {}),
  get('visitor', '/api/reflections'),
  get('visitor', '/api/notes'),
  post('visitor', '/api/notes', { title: 'x' }),
  get('visitor', '/api/notes/nope'),
  save('first', post('writer', '/api/conversations', { scriptureReference: ' John 3:16–18 ', title: '  ' })),
  save('second', post('writer', '/api/conversations', { title: 'apples Über', format: 'condensed' })),
  save('third', post('writer', '/api/conversations', 'not json')),
  get('writer', '/api/conversations/{first}'),
  get('ana', '/api/conversations/{first}'),
  patch('ana', '/api/conversations/{first}', { title: 'Mine now' }),
  remove('ana', '/api/conversations/{first}'),
  get('writer', '/api/conversations/nope'),
  patch('writer', '/api/conversations/{first}', { format: 'sonnet' }),
  patch('writer', '/api/conversations/{first}', { title: '   ' }),
  patch('writer', '/api/conversations/{first}', { title: long(101) }),
  patch('writer', '/api/conversations/{second}', { scriptureReference: '🙏'.repeat(41) }),
  patch('writer', '/api/conversations/{first}', { title: 'Beloved', tags: ['#Young-Adults', 'young adults', 'a', 'Alabaré', '#', 'god', 'shit'] }),
  patch('writer', '/api/conversations/{second}', { tags: 'hope, faith  hope\ncharity', scriptureReference: 'Psalm 23' }),
  patch('writer', '/api/conversations/{third}', { tags: [{ tag: 'hope', label: 'Hope' }, 7] }),
  patch('writer', '/api/conversations/{third}', { scriptureReference: null }),
  patch('writer', '/api/conversations/{first}/sections', { type: 'poem', content: 'x' }),
  patch('writer', '/api/conversations/{first}/sections', { type: 'heart', content: long(1001) }),
  patch('writer', '/api/conversations/{first}/sections', { type: 'content', content: verse }),
  post('writer', '/api/conversations/{first}/share'),
  patch('writer', '/api/conversations/{first}/sections', { type: 'heart', content: '  He loved first. #grace\n', authorOrigin: 'ai_assisted' }),
  patch('writer', '/api/conversations/{first}/sections', { type: 'application', content: `${long(900)}\n\n`, authorOrigin: 'nobody' }),
  patch('writer', '/api/conversations/{first}/sections', { type: 'testimony', content: long(900) }),
  post('writer', '/api/conversations/{first}/share'),
  get('reader', '/api/tags/suggest?q=young'),
  post('writer', '/api/conversations/{first}/share?acknowledgeExtension=true'),
  get('reader', '/api/tags/suggest?q=%23Young'),
  get('reader', '/api/tags/suggest?q=alabar%C3%A9'),
  get('reader', '/api/tags/suggest?q=hope'),
  get('writer', '/api/tags/suggest?q=h&limit=500'),
  get('writer', '/api/tags/suggest?q=h&limit=0'),
  get('writer', '/api/tags/suggest?q=%23'),
  post('writer', '/api/conversations/{second}/messages', { content: '  I shall not want. #rest ' }),
  post('writer', '/api/conversations/{second}/messages', { content: '  ' }),
  patch('writer', '/api/conversations/{second}/sections', { type: 'verse', content: 'Psalm 23: The Lord is my shepherd' }),
  get('writer', '/api/conversations/{second}'),
  get('writer', '/api/conversations'),
  ...[
    '', '?sort=title', '?q=beloved', '?q=ps%2023', '?q=john%203:17', '?q=shepherd', '?q=WANT', '?q=%C3%BCber', '?status=draft',
    '?status=complete', '?visibility=shared', '?visibility=private', '?section=heart', '?section=content', '?section=poem',
    '?tag=Young-Adults', '?tag=rest', '?tag=grace', '?tag=none', '?book=John', '?book=PSA', '?book=Narnia', '?from=2000-01-01&to=2100-01-01',
    '?from=2100-01-01', '?to=yesterday', '?page=9&pageSize=10', '?page=-1&pageSize=7', '?page=x',
  ].map((query) => get('writer', `/api/reflections${query}`)),
  post('writer', '/api/conversations/{first}/make-private'),
  remove('writer', '/api/conversations/{third}'),
  get('writer', '/api/conversations/{third}'),
  save('note', post('writer', '/api/notes', { title: 'Milk', body: '100% sure_thing', pinned: true })),
  save('blank', post('writer', '/api/notes', {})),
  post('writer', '/api/notes', { title: 7 }),
  post('writer', '/api/notes', { title: long(201) }),
  post('writer', '/api/notes', { body: long(20001) }),
  post('writer', '/api/notes', { pinned: 'yes' }),
  post('writer', '/api/notes', '[1]'),
  get('ana', '/api/notes/{note}'),
  patch('ana', '/api/notes/{note}', { title: 'Mine' }),
  remove('ana', '/api/notes/{note}'),
  patch('writer', '/api/notes/{blank}', { archived: true, body: 'Later' }),
  ...['', '?view=archived', '?view=trash', '?view=attic', '?q=100%25', '?q=sureXthing', '?q=MILK'].map((query) => get('writer', `/api/notes${query}`)),
  remove('writer', '/api/notes/{note}'),
  remove('writer', '/api/notes/{note}'),
  get('writer', '/api/notes?view=trash'),
  post('writer', '/api/notes/{note}/restore'),
  post('writer', '/api/notes/{note}/restore'),
  get('writer', '/api/notes/{note}'),
];

const put = (as, path, body) => ({ as, method: 'PUT', path, body });
const words = {
  provider: 'somebody else', translationId: 111, abbreviation: ' NIV ', name: 'New International Version', passageId: 'JHN.3.16',
  reference: 'John 3:16', content: 'For God so loved', copyright: '© Somebody', links: { publisher: 'https://p.example.test', youVersion: 7 },
  retrievedAt: '2026-08-16T10:00:00.000Z', extra: 'dropped',
};
const lookup = (as, translation, reference) =>
  get(as, `/api/bible/passages?translationId=${translation}&reference=${encodeURIComponent(reference)}`);
const kept = '/api/bible/reflections/{first}/passage';
const bible = [
  get('visitor', '/api/bible/status'),
  ...['', '?language=es', '?language=EN,%20tl,', '?language=en%26x', '?language=qq', '?language=xx'].map((query) =>
    get('visitor', `/api/bible/translations${query}`)),
  lookup('visitor', '', 'John 3:16'),
  lookup('visitor', '-4', 'John 3:16'),
  ...['John 3:16', 'jn 3:16–18', '', 'Romans 22:1', 'John 4:1', 'John 6:1', 'John 7:1', 'John 8:1'].map((typed) => lookup('reader', 111, typed)),
  lookup('reader', 110, 'John 3:16'),
  lookup('reader', 128, 'John 5:1'),
  lookup('reader', 999, 'John 3:16'),
  get('writer', kept),
  put('ana', kept, words),
  put('visitor', kept, words),
  put('writer', kept, words),
  get('writer', kept),
  get('ana', kept),
  remove('ana', kept),
  put('writer', kept, { ...words, abbreviation: 'NVI', links: null, copyright: '  ' }),
  get('writer', kept),
  ...[{ translationId: '111' }, { translationId: 0 }, { content: long(20001) }, { retrievedAt: 'yesterday' }, { name: ' ' }].map((wrong) =>
    put('writer', kept, { ...words, ...wrong })),
  put('writer', kept, 'not json'),
  remove('writer', kept),
  remove('writer', kept),
  get('writer', kept),
];

const bring = (as, text, more = {}) =>
  post(as, '/api/library/import', { text: typeof text === 'string' ? text : JSON.stringify(text), ...more });
const everything = ['?format=json', '?format=md&include=reflections,notes'].map((query) => `/api/library/export${query}`);
const library = [
  get('visitor', everything[0]),
  get('writer', everything[0]),
  bring('visitor', 'x'),
  bring('writer', 'x'),
  ...['?format=pdf', '?include=pictures', '?notes=0', '?notes=1', '?reflections=yes&notes=no', '?format=markdown'].map((query) =>
    get('keeper', `/api/library/export${query}`)),
  bring('keeper', {
    kind: 'chat.library',
    reflections: [
      {
        format: 'full', title: ' Beloved ', scriptureReference: 'John 3:16', tags: [{ tag: 'hope', label: 'Hope' }, 'Alabaré', 'shit', 'hope'],
        sections: { Heart: { content: ' Mine ', authorOrigin: 'ai_generated' }, c: 'Given', verse: { content: 'kept too', authorOrigin: 'x' }, other: 'x' },
        passage: { ...words, links: undefined }, visibility: 'shared', userId: 1,
      },
      { title: long(101) }, { verse: 'Short one', reference: 'Psalm 23:1' }, {}, 'nothing',
      { title: 'No id', passage: { ...words, passageId: undefined } },
      { scripture: 'Jude 1:2', heart: long(1003), tags: 'not a list' },
    ],
    notes: [
      { title: 'Pinned', body: 'a/b "é" 🙏\u2028', pinned: true, archived: 'yes' },
      { title: long(201) }, { body: long(20001) }, { title: ' ', body: '' },
    ],
  }),
  bring('keeper', { notes: [{ text: 'From text', deletedAt: '2026-08-16T10:00:00.000Z', pinned: true }] }),
  ...everything.map((path) => get('keeper', path)),
  ...[
    '', '  ', '{"kind":"other"}', '{oops', '[]', '{}', '7', JSON.stringify({ notes: Array(201).fill({ body: 'x' }) }),
  ].map((text) => bring('chooser', text)),
  bring('chooser', { notes: [{ body: 'x' }] }, { reflections: true, notes: false }),
  bring('chooser', 'x', { include: { reflections: false, notes: false } }),
  bring('chooser', 'x'),
  bring('chooser2', '[{"body":"one"},{"heart":"two"},{"title":"three"},{"pinned":true}]', { include: { notes: true } }),
  bring('chooser2', { title: 'Alone', heart: 'x' }, { include: 'notes' }),
  bring('chooser2', { title: 'Alone', body: 'x' }),
  bring('chooser2', '\uFEFF# Sunday\r\n\r\n**Scripture:** John 3:16\r\n**Tags:** hope, joy\r\nFormat: short\r\n\r\n#### Verse\r\nLoved\r\n#### Heart\r\nFull too'),
  bring('chooser2', '## Reflections\n\n### One\n\nOnly loose words: here\n\n## Notes\n\n### Two\n\n**Pinned**\n\nA body\n#### kept'),
  bring('chooser2', 'A first line\n\nAnd the rest of it'),
  bring('chooser2', long(1_500_001)),
  ...everything.map((path) => get('chooser2', path)),
  post('chooser2', '/api/library/import', '[1]'),
  post('chooser2', '/api/library/import', 'not json'),
];

const steps = [
  get('visitor', '/api/health'),
  get('visitor', '/api/health/ready'),
  get('visitor', '/api/auth/me', { Origin: 'http://localhost:5173' }),
  get('visitor', '/api/auth/me', { Origin: 'https://evil.example.test' }),
  get('visitor', '/api/auth/google/config'),
  post('visitor', '/api/auth/google', { credential: 'x' }),
  get('visitor', '/api/auth/sessions'),
  post('visitor', '/api/auth/logout'),
  post('guest', '/api/auth/guest', { creationSource: 'CHAT_START' }),
  post('guest', '/api/auth/guest'),
  get('guest', '/api/auth/me'),
  get('guest', '/api/auth/sessions'),
  post('guest', '/api/auth/send-verification'),
  post('ana', '/api/auth/register', { email: email('ana'), password: 'short' }),
  post('ana', '/api/auth/register', {}),
  post('ana', '/api/auth/register', { email: ` ${email('Ana')} `, password }),
  get('ana', '/api/auth/me'),
  post('guest', '/api/auth/register', { email: email('ana'), password }),
  post('guest', '/api/auth/register', { email: email('guest'), password }),
  get('guest', '/api/auth/me'),
  post('ana2', '/api/auth/login', { email: email('ana'), password: 'wrong password' }),
  post('ana2', '/api/auth/login', { email: email('nobody'), password }),
  post('ana2', '/api/auth/login', { email: email('ana').toUpperCase(), password }),
  post('ana3', '/api/auth/login', { email: email('ana'), password, keepSignedIn: true }),
  post('phone', '/api/auth/login', { email: email('ana'), password, keepSignedIn: true }, { Origin: 'capacitor://localhost' }),
  post('ana3', '/api/auth/logout'),
  get('ana3', '/api/auth/me'),
  post('joiner', '/api/auth/guest'),
  post('joiner', '/api/auth/login', { email: email('ana'), password }),
  get('joiner', '/api/auth/me'),
  post('leaver', '/api/auth/guest'),
  post('leaver', '/api/auth/logout'),
  get('leaver', '/api/auth/me'),
  post('leaver', '/api/auth/forget-installation'),
  get('leaver', '/api/auth/me'),
  post('ana', '/api/auth/send-verification'),
  post('visitor', '/api/auth/verify-email', { token: 'made-up' }),
  post('visitor', '/api/auth/verify-email', 'not json'),
  post('visitor', '/api/auth/forgot-password', { email: email('ana') }),
  post('visitor', '/api/auth/forgot-password', { email: email('nobody') }),
  post('visitor', '/api/auth/reset-password', { token: 'x', password: 'short' }),
  post('visitor', '/api/auth/reset-password', { token: 'x', password }),
  post('writer', '/api/auth/guest'),
  post('reader', '/api/auth/guest'),
  ...writing,
  ...bible,
  ...['keeper', 'chooser', 'chooser2'].map((name) => post(name, '/api/auth/register', { email: email(name), password })),
  ...library,
  ...Array.from({ length: 11 }, () => post('guesser', '/api/auth/login', { email: email('target'), password: 'nope-nope' })),
];

const node = new Side(nodeUrl);
const php = new Side(phpUrl);
let different = 0;
for (const step of steps) {
  const [a, b] = await Promise.all([node.send(step), php.send(step)]);
  const keys = Object.keys(a).filter((key) => JSON.stringify(a[key]) !== JSON.stringify(b[key]));
  if (!keys.length) continue;
  different += 1;
  console.log(`\n${step.method} ${step.path} as ${step.as}`);
  for (const key of keys) console.log(`  ${key}\n    node ${JSON.stringify(a[key])}\n    php  ${JSON.stringify(b[key])}`);
}
if (cookiesFile) {
  const cookies = [...node.jars].map(([name, jar]) => [name, [...jar].map(([k, v]) => `${k}=${v}`).join('; ')]);
  writeFileSync(cookiesFile, JSON.stringify(Object.fromEntries(cookies)), { mode: 0o600 });
}
console.log(`\n${steps.length} requests, ${different} answered differently.`);
process.exitCode = different ? 1 : 0;
