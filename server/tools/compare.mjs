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
const [nodeUrl, phpUrl] = process.argv.slice(2);
if (!nodeUrl || !phpUrl) throw new Error('Usage: compare.mjs <node url> <php url>');

const run = Date.now().toString(36);

class Side {
  constructor(base) {
    this.base = base;
    this.jars = new Map();
    this.labels = new Map();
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
    const response = await fetch(this.base + step.path, {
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
    return {
      status: response.status,
      type: (response.headers.get('content-type') ?? '').split(';')[0],
      cors: response.headers.get('access-control-allow-origin'),
      retry: response.headers.has('retry-after'),
      cookies: cookies.sort(),
      body: this.normalise(await response.text()),
    };
  }
}

const email = (name) => `${name}-${run}@example.test`;
const password = 'secret12';
const post = (as, path, body, headers) => ({ as, method: 'POST', path, body, headers });
const get = (as, path, headers) => ({ as, method: 'GET', path, headers });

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
console.log(`\n${steps.length} requests, ${different} answered differently.`);
process.exitCode = different ? 1 : 0;
