/*
 * The second half of compare.sh. `fill` gives the Node API data in the parts
 * the PHP API does not answer yet, so the copy has every kind of row to carry.
 * `read` then asks Node and the copy for the same things in the same browsers,
 * with the cookies Node gave out: every answer has to be the same to the
 * letter, ids and times included.
 *
 *   node server/tools/compare-copy.mjs fill <node url> <cookies file>
 *   node server/tools/compare-copy.mjs read <node url> <cookies file> <php url>
 */
import { readFileSync } from 'node:fs';

const [what, nodeUrl, cookiesFile, phpUrl] = process.argv.slice(2);
const cookies = JSON.parse(readFileSync(cookiesFile, 'utf8'));

async function send(base, as, method, path, body) {
  const response = await fetch(base + path, {
    method,
    headers: {
      ...(cookies[as] ? { Cookie: cookies[as] } : {}),
      ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
    },
    body: body === undefined ? undefined : JSON.stringify(body),
  });
  return { status: response.status, body: await response.text() };
}

async function fill() {
  const must = async (...step) => {
    const answer = await send(nodeUrl, ...step);
    if (answer.status >= 300) throw new Error(`${step.join(' ')}: ${answer.status} ${answer.body}`);
    return answer.body ? JSON.parse(answer.body) : null;
  };
  const me = async (as) => (await must(as, 'GET', '/api/auth/me'));
  const [first, second] = [await me('keeper'), await me('chooser')];

  await must('keeper', 'PATCH', '/api/profiles/me', { handle: 'keeper_one', displayName: 'Keeper Ü 🙏', favouriteVerses: ['John 3:16'] });
  await must('chooser', 'PATCH', '/api/profiles/me', { handle: 'chooser_one', displayName: 'Chooser' });
  await must('keeper', 'PATCH', '/api/profiles/me/preferences', { theme: 'dark' });

  const reflection = await must('keeper', 'POST', '/api/conversations', { title: 'Shared', scriptureReference: 'John 3:16' });
  const write = async (id) => {
    for (const type of ['content', 'heart', 'application', 'testimony']) {
      await must('keeper', 'PATCH', `/api/conversations/${id}/sections`, { type, content: `He loved first, ${type}.` });
    }
  };
  await write(reflection.id);

  const made = await must('keeper', 'POST', '/api/communities', { name: 'Young Adults', description: 'Thursdays', preset: 'private' });
  const community = made.community?.id ?? made.id;
  await must('keeper', 'POST', `/api/communities/${community}/invitations`, { email: second.email });
  await must('chooser', 'POST', `/api/communities/${community}/invitations/accept`);
  const shared = await must('keeper', 'POST', '/api/publications', {
    conversationId: reflection.id, audience: 'community', communityId: community, caption: 'For Thursday', sections: ['heart'], hashtags: '#Alabaré',
  });
  const publication = shared.publication?.id ?? shared.id;
  await must('chooser', 'POST', `/api/publications/${publication}/encouraged`, { encouraged: true });
  await must('chooser', 'POST', `/api/publications/${publication}/save`, { saved: true });
  await must('chooser', 'POST', `/api/publications/${publication}/report`, { reason: 'spam', detail: 'A test' });

  const opened = await must('keeper', 'POST', '/api/messaging/open', { handle: 'chooser_one' });
  const thread = opened.thread?.id ?? opened.id;
  const sent = await must('keeper', 'POST', `/api/messaging/threads/${thread}/messages`, { body: 'Hello 👋' });
  const message = sent.message?.id ?? sent.id;
  const waiting = await must('chooser', 'GET', '/api/messaging/requests');
  const request = waiting.items[0].id;
  await must('chooser', 'POST', `/api/messaging/requests/${request}/accept`);
  await must('chooser', 'POST', `/api/messaging/threads/${thread}/read`, { lastReadMessageId: message });
  await must('chooser', 'PUT', `/api/messaging/threads/${thread}/messages/${message}/reaction`, { emoji: '🙏' });

  /* A share whose reflection is gone still counts towards the limit. */
  const gone = await must('keeper', 'POST', '/api/conversations', { title: 'Deleted later', scriptureReference: 'John 3:17' });
  await write(gone.id);
  await must('keeper', 'POST', '/api/publications', { conversationId: gone.id, audience: 'community', communityId: community, sections: ['heart'] });
  await must('keeper', 'DELETE', `/api/conversations/${gone.id}`);
  console.log(`Filled: ${first.email} and ${second.email} share a community and a conversation.`);
}

async function read() {
  let asked = 0;
  let different = 0;
  const same = async (as, path) => {
    const [a, b] = [await send(nodeUrl, as, 'GET', path), await send(phpUrl, as, 'GET', path)];
    asked += 1;
    if (a.status !== b.status || a.body !== b.body) {
      different += 1;
      console.log(`\nGET ${path} as ${as}\n  node ${a.status} ${a.body}\n  copy ${b.status} ${b.body}`);
    }
    return a.status === 200 ? a.body : null;
  };
  for (const as of Object.keys(cookies)) {
    await same(as, '/api/auth/me');
    await same(as, '/api/notes');
    await same(as, '/api/reflections');
    const list = JSON.parse((await same(as, '/api/conversations')) ?? 'null');
    for (const { id } of list?.conversations ?? list ?? []) await same(as, `/api/conversations/${id}`);
  }
  console.log(`${asked} answers from the copy, ${different} different.`);
  process.exitCode = different || !asked ? 1 : 0;
}

await { fill, read }[what]();
