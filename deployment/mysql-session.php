<?php
/** Shared sessions survive Cloud Run restarts; MySQL locks serialize one session. */
final class VioraMysqlSessions implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface {
    private mysqli $db;
    private ?string $lock = null;
    public function open(string $path, string $name): bool {
        $this->db = new mysqli(getenv('DB_HOST') ?: 'localhost', getenv('DB_USER'), getenv('DB_PASSWORD'), getenv('DB_NAME'), (int)(getenv('DB_PORT') ?: 3306), getenv('DB_SOCKET') ?: null);
        return true;
    }
    public function close(): bool {
        $this->releaseLock();
        $this->db->close(); return true;
    }
    private function releaseLock(): void {
        if ($this->lock !== null) {
            $q = $this->db->prepare('SELECT RELEASE_LOCK(?)');
            $q->bind_param('s', $this->lock); $q->execute();
            $this->lock = null;
        }
    }
    private function lockSession(string $id): void {
        $lock = 'viora_session_' . substr(hash('sha256', $id), 0, 48);
        if ($lock === $this->lock) return;
        $this->releaseLock();
        $q = $this->db->prepare('SELECT GET_LOCK(?, 30)');
        $q->bind_param('s', $lock); $q->execute();
        if ((int)$q->get_result()->fetch_row()[0] !== 1) throw new RuntimeException('Session lock unavailable');
        $this->lock = $lock;
    }
    private function storageId(string $id): string {
        // Las sesiones anteriores a la política obligatoria no prueban que se completó 2FA.
        return hash('sha256', 'viora-2fa-obligatoria-1:' . $id);
    }
    public function validateId(string $id): bool {
        // Keep the lock through read() so a concurrent regeneration cannot invalidate this ID in between.
        $this->lockSession($id);
        $q = $this->db->prepare('SELECT 1 FROM viora_runtime_sessions WHERE id=? AND expires_at > UNIX_TIMESTAMP()');
        $key = $this->storageId($id);
        $q->bind_param('s', $key); $q->execute();
        return (bool)$q->get_result()->fetch_row();
    }
    public function read(string $id): string|false {
        $this->lockSession($id);
        $q = $this->db->prepare('SELECT payload FROM viora_runtime_sessions WHERE id=? AND expires_at > UNIX_TIMESTAMP()');
        $key = $this->storageId($id);
        $q->bind_param('s', $key); $q->execute();
        return $q->get_result()->fetch_row()[0] ?? '';
    }
    public function write(string $id, string $data): bool {
        $this->lockSession($id);
        $expires = time() + (int)ini_get('session.gc_maxlifetime');
        $q = $this->db->prepare('INSERT INTO viora_runtime_sessions (id,payload,expires_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),expires_at=VALUES(expires_at)');
        $key = $this->storageId($id);
        $q->bind_param('ssi', $key, $data, $expires); return $q->execute();
    }
    public function updateTimestamp(string $id, string $data): bool {
        $this->lockSession($id);
        $expires = time() + (int)ini_get('session.gc_maxlifetime');
        $q = $this->db->prepare('UPDATE viora_runtime_sessions SET expires_at=? WHERE id=?');
        $key = $this->storageId($id);
        $q->bind_param('is', $expires, $key);
        return $q->execute();
    }
    public function destroy(string $id): bool {
        $this->lockSession($id);
        $q = $this->db->prepare('DELETE FROM viora_runtime_sessions WHERE id=?');
        $key = $this->storageId($id);
        $q->bind_param('s', $key); return $q->execute();
    }
    public function gc(int $max_lifetime): int|false {
        $this->db->query('DELETE FROM viora_runtime_sessions WHERE expires_at <= UNIX_TIMESTAMP()');
        return $this->db->affected_rows;
    }
}
if (getenv('DB_SESSION_ENABLED') === 'true') session_set_save_handler(new VioraMysqlSessions(), true);
