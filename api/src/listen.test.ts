import { mkdtempSync, readFileSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { request } from 'node:http';
import type { Server } from 'node:net';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { createAdaptorServer } from '@hono/node-server';
import { Hono } from 'hono';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { addressOf } from './http/address.ts';
import { listenOnSocket } from './listen.ts';

let dir: string;
let path: string;
let server: Server | undefined;

beforeEach(() => {
  dir = mkdtempSync(join(tmpdir(), 'chat-listen-'));
  path = join(dir, 'api.sock');
});

afterEach(async () => {
  if (server?.listening) await new Promise((done) => server!.close(done));
  server = undefined;
  rmSync(dir, { recursive: true, force: true });
});

function start(): Promise<void> {
  const app = new Hono().get('/', (c) => c.text(addressOf(c)));
  server = createAdaptorServer({ fetch: app.fetch }) as Server;
  return new Promise((done) => listenOnSocket(server!, path, done));
}

function get(headers: Record<string, string>): Promise<string> {
  return new Promise((resolve, reject) => {
    request({ socketPath: path, path: '/', headers }, (response) => {
      let body = '';
      response.on('data', (chunk) => { body += chunk; });
      response.on('end', () => resolve(body));
    }).on('error', reject).end();
  });
}

describe('listenOnSocket', () => {
  it('answers, and names the caller the gateway forwarded', async () => {
    await start();
    expect(await get({ 'x-forwarded-for': '203.0.113.7' })).toBe('203.0.113.7');
  });

  it('is accessible to the owner only', async () => {
    await start();
    expect(statSync(path).mode & 0o777).toBe(0o600);
  });

  it('replaces the socket a killed process left behind', async () => {
    spawnSync(process.execPath, ['-e',
      "require('net').createServer().listen(process.argv[1], () => process.kill(process.pid, 'SIGKILL'))", path]);
    expect(statSync(path).isSocket()).toBe(true);
    await start();
    expect(await get({ 'x-forwarded-for': '203.0.113.8' })).toBe('203.0.113.8');
  });

  it('refuses to delete a path that is not a socket', () => {
    writeFileSync(path, 'keep me');
    const other = createAdaptorServer({ fetch: new Hono().fetch }) as Server;
    expect(() => listenOnSocket(other, path, () => {})).toThrow('is not a socket');
    expect(readFileSync(path, 'utf8')).toBe('keep me');
  });
});
