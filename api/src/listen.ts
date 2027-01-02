import { chmodSync, lstatSync, unlinkSync } from 'node:fs';
import type { Server } from 'node:net';

/*
 * Listen on a Unix socket file instead of a TCP port.
 *
 * The shared host refuses every TCP connection to a port opened by a process
 * started outside its own application manager, loopback included: the process
 * logs "listening" and nothing can reach it. A socket file is not affected.
 *
 * The file's permissions are the whole access control, so it is readable and
 * writable by the owner only. It must live outside any document root.
 */
export function listenOnSocket(server: Server, path: string, onListening: () => void): void {
  removeStaleSocket(path);
  server.listen(path, () => {
    chmodSync(path, 0o600);
    onListening();
  });
}

/*
 * A killed process leaves its socket file behind, and listening on an existing
 * path fails with EADDRINUSE. Only a socket is ever removed: a path that names
 * anything else is a configuration mistake, and deleting it could lose data.
 */
function removeStaleSocket(path: string): void {
  const found = lstatSync(path, { throwIfNoEntry: false });
  if (!found) return;
  if (!found.isSocket()) throw new Error(`API_SOCKET_PATH exists and is not a socket: ${path}`);
  unlinkSync(path);
}
