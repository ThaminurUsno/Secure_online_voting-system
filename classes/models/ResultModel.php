<?php
// classes/models/ResultModel.php - constituency winners, party seats and turnout
//
// Winners come from the ballots table only. Turnout comes from the votes table only.
// The two are never joined.

class ResultModel {
    private Database $db;

    public function __construct() {
        $this->db = Database::getInstance();
    }

    /** One entry per contested constituency, candidates sorted by votes. */
    public function areaResults(): array {
        $rows = $this->db->fetchAll(
            "SELECT a.area_id, a.name AS area_name, a.division,
                    c.candidate_id, c.name AS candidate_name, c.photo_url,
                    p.party_id, p.name AS party_name, p.abbreviation, p.color,
                    COUNT(b.ballot_uid) AS votes
             FROM areas a
             JOIN candidates c ON c.area_id = a.area_id
             JOIN parties p ON p.party_id = c.party_id
             LEFT JOIN ballots b ON b.candidate_id = c.candidate_id
             GROUP BY a.area_id, a.name, a.division, c.candidate_id, c.name, c.photo_url,
                      p.party_id, p.name, p.abbreviation, p.color
             ORDER BY a.division, a.name, votes DESC, c.name"
        );
        $electorate = [];
        foreach ($this->db->fetchAll(
            "SELECT a.area_id,
                    COUNT(u.user_id) AS registered,
                    (SELECT COUNT(*) FROM votes v WHERE v.area_id = a.area_id) AS votes_cast
             FROM areas a LEFT JOIN users u ON u.area_id = a.area_id AND u.verification_status = 'verified'
             GROUP BY a.area_id"
        ) as $e) {
            $electorate[(int)$e['area_id']] = $e;
        }

        $areas = [];
        foreach ($rows as $r) {
            $id = (int)$r['area_id'];
            if (!isset($areas[$id])) {
                $areas[$id] = [
                    'area_id' => $id, 'area_name' => $r['area_name'], 'division' => $r['division'],
                    'candidates' => [], 'total_votes' => 0, 'winner' => null, 'tie' => false, 'margin' => 0,
                    'registered' => (int)($electorate[$id]['registered'] ?? 0),
                    'votes_cast' => (int)($electorate[$id]['votes_cast'] ?? 0),
                ];
            }
            $r['votes'] = (int)$r['votes'];
            $areas[$id]['candidates'][] = $r;
            $areas[$id]['total_votes'] += $r['votes'];
        }
        foreach ($areas as &$a) {
            $top = $a['candidates'][0] ?? null;
            $second = $a['candidates'][1]['votes'] ?? 0;
            if ($top && $top['votes'] > 0) {
                if ($top['votes'] === $second) {
                    $a['tie'] = true;
                } else {
                    $a['winner'] = $top;
                    $a['margin'] = $top['votes'] - $second;
                }
            }
            $a['turnout'] = $a['registered'] > 0 ? round($a['votes_cast'] / $a['registered'] * 100, 1) : 0.0;
        }
        unset($a);
        return array_values($areas);
    }

    /**
     * Full picture: areas, party seat table, winner and headline numbers.
     * The winning party is the one with most seats; ties are broken by total votes.
     */
    public function summary(): array {
        $areas = $this->areaResults();
        $parties = [];
        $totalBallots = 0;
        $decided = 0;
        $tied = 0;

        foreach ($areas as $a) {
            foreach ($a['candidates'] as $c) {
                $pid = (int)$c['party_id'];
                $parties[$pid] ??= ['party_id' => $pid, 'name' => $c['party_name'], 'abbreviation' => $c['abbreviation'],
                                    'color' => $c['color'], 'seats' => 0, 'votes' => 0, 'contesting' => 0];
                $parties[$pid]['votes'] += $c['votes'];
                $parties[$pid]['contesting']++;
                $totalBallots += $c['votes'];
            }
            if ($a['winner']) {
                $decided++;
                $parties[(int)$a['winner']['party_id']]['seats']++;
            } elseif ($a['tie']) {
                $tied++;
            }
        }
        $parties = array_values($parties);
        usort($parties, fn($x, $y) => [$y['seats'], $y['votes']] <=> [$x['seats'], $x['votes']]);

        $contested = count($areas);
        $leader = !empty($parties) && $parties[0]['seats'] > 0 ? $parties[0] : null;
        $majority = intdiv($contested, 2) + 1;
        $registered = array_sum(array_column($areas, 'registered'));
        $cast = array_sum(array_column($areas, 'votes_cast'));

        return [
            'areas'        => $areas,
            'parties'      => $parties,
            'winner'       => $leader,
            'contested'    => $contested,
            'decided'      => $decided,
            'tied'         => $tied,
            'majority'     => $majority,
            'has_majority' => $leader !== null && $leader['seats'] >= $majority,
            'total_ballots'=> $totalBallots,
            'registered'   => $registered,
            'turnout'      => $registered > 0 ? round($cast / $registered * 100, 1) : 0.0,
        ];
    }
}
