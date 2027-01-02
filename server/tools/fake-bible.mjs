/*
 * A stand-in for the Bible provider, so a comparison needs no key and no
 * network:  node server/tools/fake-bible.mjs 8003
 */
import { createServer } from 'node:http';

const bible = (id, code, short, name, language, more = {}) => ({
  id, abbreviation: code, localized_abbreviation: short, localized_title: name, title: name, language_tag: language,
  copyright: null, ...more,
});
const bibles = [
  bible(110, 'NIrV', 'NIrV', 'New International Reader’s Version', 'en'),
  bible(111, 'NIV11', 'NIV', 'New International Version', 'en', { publisher_url: 'https://publisher.example.test/niv' }),
  bible(206, 'engWEBUS', 'WEBUS', 'World English Bible', 'en'),
  bible(1, '', '', '', 'en'),
  bible(177, 'ABTAG', 'ABTAG', 'Ang Biblia', 'tl'),
  bible(128, 'NVI', 'NVI', 'Nueva Versión Internacional', 'es', { youversion_deep_link: 'https://app.example.test/128' }),
];

createServer((request, response) => {
  const url = new URL(request.url, 'http://fake');
  const answer = (status, body) => {
    response.writeHead(status, { 'Content-Type': 'application/json' });
    response.end(typeof body === 'string' ? body : JSON.stringify(body));
  };
  if (request.headers['x-yvp-app-key'] !== 'compare-key') return answer(401, {});
  const [, , id, , usfm] = url.pathname.split('/');
  if (id === undefined) {
    const language = url.searchParams.get('language_ranges[]');
    if (language === 'de') return answer(503, {});
    if (language === 'qq') return answer(429, {});
    const rows = bibles.filter((one) => one.language_tag === language);
    const from = Number(url.searchParams.get('page_token') ?? 0);
    return answer(200, { data: rows.slice(from, from + 2), next_page_token: from + 2 < rows.length ? String(from + 2) : null });
  }
  if (usfm === undefined) {
    const found = bibles.find((one) => String(one.id) === id);
    return id === '206' ? answer(404, {}) : answer(200, { ...found, copyright: id === '110' ? null : `© Publisher ${id}` });
  }
  const verse = decodeURIComponent(usfm);
  if (verse.startsWith('JHN.4')) return answer(404, {});
  if (verse.startsWith('JHN.5')) return answer(500, 'broken');
  if (verse.startsWith('JHN.6')) return answer(200, 'not json');
  if (verse.startsWith('JHN.7')) return answer(200, { id: verse, content: '  ' });
  if (verse.startsWith('JHN.8')) return answer(403, {});
  return answer(200, { id: verse, reference: `Reader’s ${verse}`, content: ` For God so loved (${id}) ` });
}).listen(Number(process.argv[2]), '127.0.0.1');
