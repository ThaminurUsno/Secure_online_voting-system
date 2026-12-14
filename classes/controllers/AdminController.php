<?php
// classes/controllers/AdminController.php

class AdminController {
    private CandidateModel     $candidateModel;
    private UserModel          $userModel;
    private PartyModel         $partyModel;
    private AreaModel          $areaModel;
    private ElectionStateModel $electionState;
    private Database           $db;

    public function __construct() {
        $this->candidateModel = new CandidateModel();
        $this->userModel      = new UserModel();
        $this->partyModel     = new PartyModel();
        $this->areaModel      = new AreaModel();
        $this->electionState  = new ElectionStateModel();
        $this->db             = Database::getInstance();
    }

    private function audited(callable $fn, string $type, string $description): void {
        (new AuditDecorator(new ConcreteAction($fn), $type, $description, 'admin', null))->execute();
    }

    // ---- Parties ------------------------------------------------------------------
    public function addParty(array $data): array {
        $name  = trim($data['name'] ?? '');
        $abbr  = strtoupper(trim($data['abbreviation'] ?? ''));
        $color = trim($data['color'] ?? '#0E7C4A');
        $desc  = trim($data['description'] ?? '');

        if ($name === '' || $abbr === '') return ['success' => false, 'message' => 'A party needs a name and an abbreviation.'];
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) return ['success' => false, 'message' => 'Pick a valid colour.'];
        if ($this->partyModel->findByName($name)) return ['success' => false, 'message' => "A party called '{$name}' already exists."];
        if ($this->partyModel->findByAbbreviation($abbr)) return ['success' => false, 'message' => "The abbreviation {$abbr} is already used."];

        $this->audited(fn() => $this->partyModel->create($name, $abbr, $color, $desc), 'PARTY_ADDED', "Admin added party: {$name} ({$abbr})");
        return ['success' => true, 'message' => "{$name} was added."];
    }

    public function updateParty(int $id, array $data): array {
        $party = $this->partyModel->findById($id);
        if (!$party) return ['success' => false, 'message' => 'Party not found.'];
        $name  = trim($data['name'] ?? '');
        $abbr  = strtoupper(trim($data['abbreviation'] ?? ''));
        $color = trim($data['color'] ?? '');
        if ($name === '' || $abbr === '' || !preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            return ['success' => false, 'message' => 'Name, abbreviation and a valid colour are required.'];
        }
        foreach ([$this->partyModel->findByName($name), $this->partyModel->findByAbbreviation($abbr)] as $dupe) {
            if ($dupe && (int)$dupe['party_id'] !== $id) return ['success' => false, 'message' => 'Another party already uses that name or abbreviation.'];
        }
        $this->audited(fn() => $this->partyModel->update($id, $name, $abbr, $color, trim($data['description'] ?? '')), 'PARTY_UPDATED', "Admin updated party: {$name}");
        return ['success' => true, 'message' => "{$name} was updated."];
    }

    public function removeParty(int $id): array {
        $party = $this->partyModel->findById($id);
        if (!$party) return ['success' => false, 'message' => 'Party not found.'];
        if ($this->partyModel->hasCandidates($id)) {
            return ['success' => false, 'message' => 'This party still has candidates. Remove them first.'];
        }
        $this->audited(fn() => $this->partyModel->delete($id), 'PARTY_REMOVED', "Admin removed party: {$party['name']}");
        return ['success' => true, 'message' => "{$party['name']} was removed."];
    }

    // ---- Constituencies -----------------------------------------------------------
    public function addArea(array $data): array {
        $name = trim($data['name'] ?? '');
        $division = trim($data['division'] ?? '');
        if ($name === '' || $division === '') return ['success' => false, 'message' => 'A constituency needs a name and a division.'];
        if ($this->areaModel->findByName($name)) return ['success' => false, 'message' => "{$name} already exists."];
        $this->audited(fn() => $this->areaModel->create($name, $division), 'AREA_ADDED', "Admin added constituency: {$name} ({$division})");
        return ['success' => true, 'message' => "{$name} was added."];
    }

    public function removeArea(int $id): array {
        $area = $this->areaModel->findById($id);
        if (!$area) return ['success' => false, 'message' => 'Constituency not found.'];
        $use = $this->areaModel->usage($id);
        if ($use['voters'] > 0 || $use['candidates'] > 0) {
            return ['success' => false, 'message' => "{$area['name']} still has {$use['voters']} voter(s) and {$use['candidates']} candidate(s), so it cannot be removed."];
        }
        $this->audited(fn() => $this->areaModel->delete($id), 'AREA_REMOVED', "Admin removed constituency: {$area['name']}");
        return ['success' => true, 'message' => "{$area['name']} was removed."];
    }

    // ---- Candidates ---------------------------------------------------------------
    private function storePhoto(array $files): ?string {
        if (empty($files['photo']['tmp_name']) || ($files['photo']['error'] ?? 0) !== UPLOAD_ERR_OK) return null;
        if ($files['photo']['size'] > 3 * 1024 * 1024) return null;
        $info = @getimagesize($files['photo']['tmp_name']);
        $ext = match ($info['mime'] ?? '') { 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => null };
        if (!$ext) return null;
        $dir = __DIR__ . '/../../assets/images/candidates/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $file = 'candidate_' . bin2hex(random_bytes(6)) . '.' . $ext;
        return move_uploaded_file($files['photo']['tmp_name'], $dir . $file) ? '/assets/images/candidates/' . $file : null;
    }

    public function addCandidate(array $data, array $files = []): array {
        $name    = trim($data['name'] ?? '');
        $partyId = (int)($data['party_id'] ?? 0);
        $areaId  = (int)($data['area_id'] ?? 0);
        $bio     = trim($data['bio'] ?? '');
        if ($name === '' || !$partyId || !$areaId) return ['success' => false, 'message' => 'Name, party and constituency are required.'];

        $party = $this->partyModel->findById($partyId);
        $area  = $this->areaModel->findById($areaId);
        if (!$party || !$area) return ['success' => false, 'message' => 'Choose a party and a constituency from the lists.'];

        // One candidate per party per constituency. Independents may be several.
        if ($party['abbreviation'] !== 'IND' && $this->candidateModel->partyHasCandidateInArea($partyId, $areaId)) {
            return ['success' => false, 'message' => "{$party['name']} already has a candidate in {$area['name']}."];
        }
        $photo = $this->storePhoto($files) ?? '';
        $this->audited(fn() => $this->candidateModel->create($name, $partyId, $areaId, $bio, $photo),
            'CANDIDATE_ADDED', "Admin added candidate: {$name} ({$party['name']}, {$area['name']})");
        return ['success' => true, 'message' => "{$name} was added to {$area['name']}."];
    }

    public function updateCandidate(int $id, array $data, array $files = []): array {
        $c = $this->candidateModel->findById($id);
        if (!$c) return ['success' => false, 'message' => 'Candidate not found.'];
        $name = trim($data['name'] ?? '');
        $bio  = trim($data['bio'] ?? '');
        if ($name === '') return ['success' => false, 'message' => 'A candidate needs a name.'];
        // Party and constituency are fixed once ballots exist, otherwise the result would be rewritten.
        $partyId = (int)$c['party_id'];
        $areaId  = (int)$c['area_id'];
        if (!$this->candidateModel->hasVotes($id)) {
            $partyId = (int)($data['party_id'] ?? $partyId);
            $areaId  = (int)($data['area_id'] ?? $areaId);
            $party = $this->partyModel->findById($partyId);
            if (!$party || !$this->areaModel->findById($areaId)) return ['success' => false, 'message' => 'Choose a valid party and constituency.'];
            if ($party['abbreviation'] !== 'IND' && $this->candidateModel->partyHasCandidateInArea($partyId, $areaId, $id)) {
                return ['success' => false, 'message' => 'That party already has a candidate in that constituency.'];
            }
        }
        $photo = $this->storePhoto($files);
        $this->audited(fn() => $this->candidateModel->update($id, $name, $partyId, $areaId, $bio, $photo),
            'CANDIDATE_UPDATED', "Admin updated candidate: {$name}");
        return ['success' => true, 'message' => "{$name} was updated."];
    }

    public function removeCandidate(int $id): array {
        $c = $this->candidateModel->findById($id);
        if (!$c) return ['success' => false, 'message' => 'Candidate not found.'];
        if ($this->candidateModel->hasVotes($id)) {
            return ['success' => false, 'message' => 'Ballots have already been cast for this candidate, so they cannot be removed.'];
        }
        $this->audited(fn() => $this->candidateModel->delete($id), 'CANDIDATE_REMOVED', "Admin removed candidate: {$c['name']} ({$c['party_name']})");
        return ['success' => true, 'message' => "{$c['name']} was removed."];
    }

    // ---- Moderators ---------------------------------------------------------------
    public function assignModerator(int $userId): array {
        $user = $this->userModel->findById($userId);
        if (!$user) return ['success' => false, 'message' => 'User not found.'];
        if ($user['verification_status'] !== 'verified') return ['success' => false, 'message' => 'Only verified voters can become moderators.'];
        if ($user['is_banned']) return ['success' => false, 'message' => 'A banned voter cannot become a moderator.'];
        if ($user['role'] === 'moderator') return ['success' => false, 'message' => 'That person is already a moderator.'];
        $this->audited(fn() => $this->userModel->assignModerator($userId), 'MODERATOR_ASSIGNED', "Admin assigned moderator role to: {$user['full_name']}");
        return ['success' => true, 'message' => "{$user['full_name']} is now a moderator."];
    }

    public function revokeModerator(int $userId): array {
        $user = $this->userModel->findById($userId);
        if (!$user) return ['success' => false, 'message' => 'User not found.'];
        $this->audited(fn() => $this->userModel->revokeModerator($userId), 'MODERATOR_REVOKED', "Admin revoked moderator role from: {$user['full_name']}");
        return ['success' => true, 'message' => "{$user['full_name']} is a regular voter again."];
    }

    // ---- Election lifecycle ---------------------------------------------------------
    private function move(string $to, string $action, string $log, string $ok, string $fail): array {
        if (!$this->electionState->transition($to)) return ['success' => false, 'message' => $fail];
        AuditLogger::log($action, $log, 'admin', null);
        return ['success' => true, 'message' => $ok];
    }

    public function pauseElection(): array   { return $this->move('paused',    'ELECTION_PAUSED',   'Admin paused the election',   'Voting is paused.', 'The election can only be paused while voting is open.'); }
    public function resumeElection(): array  { return $this->move('active',    'ELECTION_RESUMED',  'Admin resumed the election',  'Voting is open again.', 'Only a paused election can be resumed.'); }
    public function closeElection(): array   { return $this->move('closed',    'ELECTION_CLOSED',   'Admin closed the election',   'Voting is closed. No more ballots can be cast.', 'The election cannot be closed from its current state.'); }
    public function publishResults(): array  { return $this->move('published', 'RESULTS_PUBLISHED', 'Admin published the results', 'Results are now visible to voters.', 'Close the election before publishing results.'); }

    // ---- Audit trail --------------------------------------------------------------
    public function getAuditLogs(int $page = 1, int $perPage = 30, array $filters = []): array {
        $where = ['1=1']; $types = ''; $params = [];
        if (!empty($filters['action'])) { $where[] = 'action_type = ?'; $types .= 's'; $params[] = $filters['action']; }
        if (!empty($filters['role']))   { $where[] = 'actor_role = ?';  $types .= 's'; $params[] = $filters['role']; }
        if (!empty($filters['q'])) {
            $where[] = 'description LIKE ?'; $types .= 's';
            $params[] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        }
        $w = implode(' AND ', $where);
        $total = (int)$this->db->fetchValue("SELECT COUNT(*) FROM audit_logs WHERE $w", $types, ...$params);
        $pages = max(1, (int)ceil($total / $perPage));
        $page  = min(max(1, $page), $pages);
        $logs = $this->db->fetchAll(
            "SELECT * FROM audit_logs WHERE $w ORDER BY log_id DESC LIMIT ? OFFSET ?",
            $types . 'ii', ...array_merge($params, [$perPage, ($page - 1) * $perPage])
        );
        return ['logs' => $logs, 'total' => $total, 'page' => $page, 'per_page' => $perPage, 'total_pages' => $pages];
    }

    public function auditActionTypes(): array {
        return array_column($this->db->fetchAll("SELECT DISTINCT action_type FROM audit_logs ORDER BY action_type"), 'action_type');
    }
}
