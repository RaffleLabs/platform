<?php

namespace RaffleLabs\Verity\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database triggers that back up the engine's own rules, so a bug in the host, a stray tinker
 * session or a hand-written UPDATE can't quietly change a result:
 *
 *  - the audit log is append-only
 *  - entries and entry groups are frozen once a competition closes; who they belong to is fixed then
 *  - an entry's number and instant-win link never change, and a played entry stays played
 *  - the instant-win table, its prizes and the end prizes are fixed once a competition leaves draft
 *  - a competition's commitment, entry hash, beacon, draw seed and revealed seed can't be changed once
 *    set; status can't go backwards (no re-rolls); price and ticket count are fixed once anything sold
 *  - the closing time is fixed once anything has sold, except by verity:extend (on the audit chain first);
 *    only a competition with no entries can be void, and only one below its minimum can be carried over
 *  - one entry per ticket label in a VERITY-1 or VERITY-2 competition (VERITY-3: unique by label + sequence)
 *  - winners can't be deleted, moved to another entry, owner or prize, recorded twice for one entry, or
 *    recorded for an entry in another competition / an entry that has no instant win
 *  - a redraw's commitment never changes and its result is written once
 *
 * They raise the bar; they don't stop someone who can drop triggers. That is what the audit chain
 * anchors and the public verifiers are for (docs/verity/THREAT-MODEL.md). SQLite and MySQL/MariaDB are
 * covered; other drivers get none (verity:check FAILs in production, see missing()).
 */
final class IntegrityGuards
{
    public const MESSAGE = 'Integrity guard';

    private const FROZEN = "('closed','drawn','void','carried')";

    private const PUBLISHED = "('live','paused','closed','drawn','void','carried')";

    /** Guards that need a column added after the first migration (installed once it exists). */
    private const NEEDS_COLUMN = ['verity_comp_method_fixed' => 'draw_method', 'verity_comp_tool_sealed' => 'external_tool_url',
        'verity_comp_choice_fixed' => 'prize_choice', 'verity_groups_ranking_fixed' => 'ranking',
        'verity_boost_no_update' => 'prize_keys', 'verity_boost_no_delete' => 'prize_keys'];

    /**
     * name => [table, timing/event, condition (null = always), message]. The message is written as the body of an
     * SQL string literal (a quote doubled: can''t), so it goes into the trigger as it is.
     *
     * Every part is a literal in this file (no input reaches it), so the trigger SQL built from it is too.
     *
     * @return array<literal-string, array{0:literal-string, 1:literal-string, 2:literal-string|null, 3:literal-string}>
     */
    public static function rules(string $driver): array
    {
        return [
            'verity_audit_no_update' => ['verity_audit_events', 'BEFORE UPDATE', null, 'audit events are append-only'],
            'verity_audit_no_delete' => ['verity_audit_events', 'BEFORE DELETE', null, 'audit events are append-only'],

            'verity_entries_frozen_insert' => ['verity_entries', 'BEFORE INSERT', self::status('NEW').' IN '.self::FROZEN, 'entries are frozen once a competition closes'],
            'verity_entries_frozen_delete' => ['verity_entries', 'BEFORE DELETE', self::status('OLD').' IN '.self::FROZEN, 'entries are frozen once a competition closes'],
            'verity_entries_frozen_update' => ['verity_entries', 'BEFORE UPDATE',
                '('.self::ne($driver, 'NEW.entry_group_id', 'OLD.entry_group_id').' OR '.self::ne($driver, 'NEW.label', 'OLD.label').' OR '.self::ne($driver, 'NEW.source', 'OLD.source').') AND '.self::status('OLD').' IN '.self::FROZEN,
                'entries are frozen once a competition closes'],
            'verity_entries_fixed' => ['verity_entries', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.competition_id', 'OLD.competition_id').' OR '.self::ne($driver, 'NEW.number', 'OLD.number').' OR '.self::ne($driver, 'NEW.instant_ticket_id', 'OLD.instant_ticket_id'),
                'a ticket number and its instant-win link never change'],
            // One entry per label in a VERITY-1 or VERITY-2 competition. A VERITY-3 competition takes several
            // entries per label (spec §13.1), each its own label #n (unique competition, label, label_seq).
            'verity_entries_label_once' => ['verity_entries', 'BEFORE INSERT',
                "NEW.label IS NOT NULL AND COALESCE((SELECT spec FROM verity_competitions WHERE id = NEW.competition_id), 'VERITY-1') <> 'VERITY-3'"
                .' AND (NEW.label_seq <> 1 OR EXISTS (SELECT 1 FROM verity_entries e WHERE e.competition_id = NEW.competition_id AND e.label = NEW.label))',
                'a ticket label has one entry per competition in a VERITY-1 or VERITY-2 competition'],
            // Where an entry came from (carry-over, spec §13.3) and its label number are written once.
            'verity_entries_origin_fixed' => ['verity_entries', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.label_seq', 'OLD.label_seq').' OR '.self::ne($driver, 'NEW.origin_ref', 'OLD.origin_ref').' OR '.self::ne($driver, 'NEW.carried_from_entry_id', 'OLD.carried_from_entry_id'),
                'an entry\'\'s label number and origin never change'],
            // A played entry stays played: un-revealing a winning entry would let it be revealed (and won) again.
            'verity_entries_played' => ['verity_entries', 'BEFORE UPDATE', 'OLD.revealed_at IS NOT NULL AND '.self::ne($driver, 'NEW.revealed_at', 'OLD.revealed_at'),
                'a played entry can\'\'t be un-played'],

            'verity_groups_fixed' => ['verity_entry_groups', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.reference', 'OLD.reference').' OR '.self::ne($driver, 'NEW.owner_tag', 'OLD.owner_tag').' OR '.self::ne($driver, 'NEW.competition_id', 'OLD.competition_id'),
                'entry group references and owner tags never change'],
            // Who gets paid: once entries close, an entry group's owner is fixed.
            'verity_groups_frozen_owner' => ['verity_entry_groups', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.owner_ref', 'OLD.owner_ref').' AND '.self::status('OLD').' IN '.self::FROZEN,
                'who an entry belongs to is fixed once a competition closes'],
            'verity_groups_frozen_delete' => ['verity_entry_groups', 'BEFORE DELETE', self::status('OLD').' IN '.self::FROZEN, 'entries are frozen once a competition closes'],

            // Spec §17: after publish, a row gets in only as part of an addition that is committed and not yet sealed, for
            // this competition, while it's on sale, and (a ticket) never on a number that has been issued.
            'verity_iwt_locked_insert' => ['verity_instant_tickets', 'BEFORE INSERT', self::status('NEW').' IN '.self::PUBLISHED.(self::additions()
                ? ' AND NOT (NEW.addition_id IS NOT NULL AND '.self::status('NEW')." IN ('live','paused')"
                    ." AND EXISTS (SELECT 1 FROM verity_instant_additions a WHERE a.id = NEW.addition_id AND a.competition_id = NEW.competition_id AND a.status = 'committed')"
                    .' AND NOT EXISTS (SELECT 1 FROM verity_entries e WHERE e.competition_id = NEW.competition_id AND e.number = NEW.ticket_number))'
                : ''), 'the instant-win table is fixed once a competition is published'],
            'verity_iwt_locked_update' => ['verity_instant_tickets', 'BEFORE UPDATE', self::status('OLD').' IN '.self::PUBLISHED, 'the instant-win table is fixed once a competition is published'],
            'verity_iwt_locked_delete' => ['verity_instant_tickets', 'BEFORE DELETE', self::status('OLD').' IN '.self::PUBLISHED, 'the instant-win table is fixed once a competition is published'],
            'verity_iwp_locked_insert' => ['verity_instant_prizes', 'BEFORE INSERT', self::status('NEW').' IN '.self::PUBLISHED.(self::additions()
                ? ' AND NOT (NEW.addition_id IS NOT NULL AND '.self::status('NEW')." IN ('live','paused')"
                    ." AND EXISTS (SELECT 1 FROM verity_instant_additions a WHERE a.id = NEW.addition_id AND a.competition_id = NEW.competition_id AND a.status = 'committed'))"
                : ''), 'prizes are fixed once a competition is published'],
            // An addition (spec §17) is made only while the competition is on sale, one open at a time; it's never deleted,
            // and once committed only its seal is written (randomness, window, table hash, status, once).
            'verity_add_insert' => ['verity_instant_additions', 'BEFORE INSERT',
                self::status('NEW')." NOT IN ('live','paused') OR NEW.status <> 'committed' OR NEW.sealed_at IS NOT NULL OR NEW.table_hash IS NOT NULL"
                ." OR EXISTS (SELECT 1 FROM verity_instant_additions a WHERE a.competition_id = NEW.competition_id AND a.status = 'committed')",
                'prizes can be added only to a competition on sale, one addition at a time'],
            'verity_add_no_delete' => ['verity_instant_additions', 'BEFORE DELETE', null, 'an instant-prize addition can\'\'t be deleted'],
            'verity_add_fixed' => ['verity_instant_additions', 'BEFORE UPDATE', implode(' OR ', [
                "OLD.status <> 'committed'",
                "NEW.status NOT IN ('sealed','abandoned')",
                self::ne($driver, 'NEW.competition_id', 'OLD.competition_id'), self::ne($driver, 'NEW.number', 'OLD.number'),
                self::ne($driver, 'NEW.reason', 'OLD.reason'), self::ne($driver, 'NEW.prizes', 'OLD.prizes'), self::ne($driver, 'NEW.max_tickets', 'OLD.max_tickets'),
                self::ne($driver, 'NEW.excluded_numbers', 'OLD.excluded_numbers'), self::ne($driver, 'NEW.excluded_hash', 'OLD.excluded_hash'),
                self::ne($driver, 'NEW.excluded_count', 'OLD.excluded_count'), self::ne($driver, 'NEW.beacon_source', 'OLD.beacon_source'),
                self::ne($driver, 'NEW.beacon_round', 'OLD.beacon_round'), self::ne($driver, 'NEW.drand_latest_round', 'OLD.drand_latest_round'),
                self::ne($driver, 'NEW.committed_at', 'OLD.committed_at'),
                '(OLD.beacon_randomness IS NOT NULL AND '.self::ne($driver, 'NEW.beacon_randomness', 'OLD.beacon_randomness').')',
            ]), 'an instant-prize addition is fixed once committed (only its seal is written, once)'],
            // A hunt (spec §18) is sealed before any ticket of its competition is issued, never deleted, and fixed once
            // committed: only its reveal is written, once, and never while the competition is on sale. Picks are written
            // once, for a number on the board and a ticket that won the hunt's symbol, while the hunt is unrevealed.
            'verity_hunt_insert' => ['verity_hunts', 'BEFORE INSERT',
                self::status('NEW')." NOT IN ('draft','live','paused') OR NEW.revealed_seed IS NOT NULL OR NEW.revealed_at IS NOT NULL"
                .' OR EXISTS (SELECT 1 FROM verity_entries e WHERE e.competition_id = NEW.competition_id)',
                'a hunt is sealed before any ticket is issued'],
            'verity_hunt_no_delete' => ['verity_hunts', 'BEFORE DELETE', null, 'a hunt can\'\'t be deleted'],
            'verity_hunt_fixed' => ['verity_hunts', 'BEFORE UPDATE', implode(' OR ', [
                self::ne($driver, 'NEW.competition_id', 'OLD.competition_id'), self::ne($driver, 'NEW.symbol_key', 'OLD.symbol_key'),
                self::ne($driver, 'NEW.symbol_name', 'OLD.symbol_name'), self::ne($driver, 'NEW.size', 'OLD.size'),
                self::ne($driver, 'NEW.prizes', 'OLD.prizes'), self::ne($driver, 'NEW.prizes_hash', 'OLD.prizes_hash'),
                self::ne($driver, 'NEW.commitment', 'OLD.commitment'), self::ne($driver, 'NEW.committed_at', 'OLD.committed_at'),
                '(OLD.revealed_seed IS NOT NULL AND ('.self::ne($driver, 'NEW.revealed_seed', 'OLD.revealed_seed').' OR '.self::ne($driver, 'NEW.revealed_at', 'OLD.revealed_at').'))',
                '(NEW.revealed_seed IS NOT NULL AND '.self::status('NEW')." IN ('draft','live','paused'))",
            ]), 'a hunt is fixed once committed (only its reveal is written, once, after the close)'],
            'verity_hunt_pick_insert' => ['verity_hunt_picks', 'BEFORE INSERT', implode(' OR ', [
                '(SELECT revealed_at FROM verity_hunts h WHERE h.id = NEW.hunt_id AND h.competition_id = NEW.competition_id) IS NOT NULL',
                'NOT EXISTS (SELECT 1 FROM verity_hunts h WHERE h.id = NEW.hunt_id AND h.competition_id = NEW.competition_id AND NEW.number >= 1 AND NEW.number <= h.size AND NEW.prize >= 1 AND NEW.prize <= h.size)',
                'NOT EXISTS (SELECT 1 FROM verity_entries e JOIN verity_instant_tickets t ON t.id = e.instant_ticket_id JOIN verity_instant_prizes p ON p.id = t.instant_prize_id'
                .' WHERE e.id = NEW.entry_id AND e.competition_id = NEW.competition_id AND e.number = NEW.ticket_number'
                .' AND p.key = (SELECT symbol_key FROM verity_hunts h WHERE h.id = NEW.hunt_id))',
            ]), 'a hunt pick needs an open hunt, a number on the board and a ticket that won its symbol'],
            'verity_hunt_pick_no_update' => ['verity_hunt_picks', 'BEFORE UPDATE', null, 'a hunt pick can\'\'t be changed'],
            'verity_hunt_pick_no_delete' => ['verity_hunt_picks', 'BEFORE DELETE', null, 'a hunt pick can\'\'t be deleted'],
            'verity_iwp_locked_update' => ['verity_instant_prizes', 'BEFORE UPDATE', self::status('OLD').' IN '.self::PUBLISHED, 'prizes are fixed once a competition is published'],
            'verity_iwp_locked_delete' => ['verity_instant_prizes', 'BEFORE DELETE', self::status('OLD').' IN '.self::PUBLISHED, 'prizes are fixed once a competition is published'],
            'verity_ep_locked_insert' => ['verity_end_prizes', 'BEFORE INSERT', self::status('NEW').' IN '.self::PUBLISHED, 'end prizes are fixed once a competition is published'],
            'verity_ep_locked_update' => ['verity_end_prizes', 'BEFORE UPDATE', self::status('OLD').' IN '.self::PUBLISHED, 'end prizes are fixed once a competition is published'],
            'verity_ep_locked_delete' => ['verity_end_prizes', 'BEFORE DELETE', self::status('OLD').' IN '.self::PUBLISHED, 'end prizes are fixed once a competition is published'],

            'verity_comp_committed' => ['verity_competitions', 'BEFORE UPDATE',
                "OLD.status <> 'draft' AND (".self::ne($driver, 'NEW.commitment', 'OLD.commitment').' OR '.self::ne($driver, 'NEW.ref', 'OLD.ref').' OR '.self::ne($driver, 'NEW.instant_table_hash', 'OLD.instant_table_hash').')',
                'the seed commitment and instant-win table are fixed once published'],
            // The spec a competition's seed and instant-win table were made under, and how its ticket
            // numbers are given out, are written once (at creation) and never change: it's verified with them.
            'verity_comp_spec_fixed' => ['verity_competitions', 'BEFORE UPDATE',
                '(OLD.spec IS NOT NULL AND '.self::ne($driver, 'NEW.spec', 'OLD.spec').') OR (OLD.ticket_allocation IS NOT NULL AND '.self::ne($driver, 'NEW.ticket_allocation', 'OLD.ticket_allocation').')',
                'the draw spec and ticket allocation are fixed once set'],
            'verity_comp_sealed' => ['verity_competitions', 'BEFORE UPDATE', implode(' OR ', [
                '(OLD.entries_hash IS NOT NULL AND '.self::ne($driver, 'NEW.entries_hash', 'OLD.entries_hash').')',
                '(OLD.entries_count IS NOT NULL AND '.self::ne($driver, 'NEW.entries_count', 'OLD.entries_count').')',
                '(OLD.revealed_seed IS NOT NULL AND '.self::ne($driver, 'NEW.revealed_seed', 'OLD.revealed_seed').')',
                '(OLD.draw_seed IS NOT NULL AND '.self::ne($driver, 'NEW.draw_seed', 'OLD.draw_seed').')',
                '(OLD.beacon_randomness IS NOT NULL AND '.self::ne($driver, 'NEW.beacon_randomness', 'OLD.beacon_randomness').')',
                '(OLD.beacon_signature IS NOT NULL AND '.self::ne($driver, 'NEW.beacon_signature', 'OLD.beacon_signature').')',
                "(OLD.status = 'closed' AND OLD.beacon_round IS NOT NULL AND ".self::ne($driver, 'NEW.beacon_round', 'OLD.beacon_round').')',
                "(OLD.status = 'drawn' AND (".self::ne($driver, 'NEW.beacon_round', 'OLD.beacon_round').' OR '.self::ne($driver, 'NEW.beacon_source', 'OLD.beacon_source').'))',
                "(OLD.status = 'closed' AND NEW.status NOT IN ('closed','drawn'))",
                "(OLD.status IN ('drawn','void','carried') AND NEW.status <> OLD.status)",
                '(NEW.winner_count < OLD.winner_count AND OLD.status IN '.self::FROZEN.')',
                '(OLD.tickets_sold > 0 AND ('.self::ne($driver, 'NEW.ticket_price_pence', 'OLD.ticket_price_pence').' OR '.self::ne($driver, 'NEW.max_tickets', 'OLD.max_tickets').'))',
                '(NEW.tickets_sold < OLD.tickets_sold)',
            ]), 'a closed or drawn competition can\'\'t be changed or re-run'],
            // The closing time is part of the terms (threat model G-12): once anything has sold, or once the
            // competition has closed, it changes only through verity:extend, which first puts a
            // competition.extended event on the audit chain whose `to` is exactly the new time.
            'verity_comp_closes_fixed' => ['verity_competitions', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.closes_at', 'OLD.closes_at').' AND (OLD.tickets_sold > 0 OR OLD.status IN '.self::FROZEN.') AND NOT EXISTS (SELECT 1 FROM verity_audit_events e'
                ." WHERE e.competition_id = OLD.id AND e.type = 'competition.extended' AND ".self::jsonTo($driver, 'e.payload').' = '.self::iso($driver, 'NEW.closes_at').')',
                'the closing time is fixed once entries have been sold (extend it with verity:extend)'],
            // Only a competition with no entries is void: a void one with entries would drop them from the draw.
            'verity_comp_void_empty' => ['verity_competitions', 'BEFORE UPDATE',
                "NEW.status = 'void' AND OLD.status <> 'void' AND EXISTS (SELECT 1 FROM verity_entries e WHERE e.competition_id = OLD.id)",
                'only a competition with no entries can be void'],
            // Only a competition that closed below its minimum carries its entries over (spec §13.3): a carried
            // competition is never drawn, so carrying one that reached its minimum would take its draw away.
            'verity_comp_carried_below' => ['verity_competitions', 'BEFORE UPDATE',
                "NEW.status = 'carried' AND OLD.status <> 'carried' AND (OLD.status NOT IN ('live','paused') OR NEW.min_entries IS NULL OR NEW.entries_count IS NULL OR NEW.entries_count >= NEW.min_entries)",
                'only a competition that closed below its minimum can be carried over'],
            // The minimum (and how long a carried round runs) is part of the terms: fixed once anything sells;
            // where a carried competition's entries went is written once.
            'verity_comp_minimum_locked' => ['verity_competitions', 'BEFORE UPDATE',
                '(OLD.tickets_sold > 0 AND ('.self::ne($driver, 'NEW.min_entries', 'OLD.min_entries').' OR '.self::ne($driver, 'NEW.carry_days', 'OLD.carry_days').'))'
                .' OR (OLD.carried_into IS NOT NULL AND '.self::ne($driver, 'NEW.carried_into', 'OLD.carried_into').')',
                'the minimum entries are fixed once entries have been sold, and a carry-over\'\'s destination once set'],

            // How the competition is drawn (spec §16) is part of its terms: fixed once it leaves draft.
            // Spec §21: whether winners get prizes by their ranking is part of the terms; a ranking, once given, stays.
            'verity_comp_choice_fixed' => ['verity_competitions', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.prize_choice', 'OLD.prize_choice')." AND OLD.status <> 'draft'",
                'prize choice is fixed once a competition is published'],
            'verity_groups_ranking_fixed' => ['verity_entry_groups', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.ranking', 'OLD.ranking'),
                'a prize ranking never changes once given'],
            // Spec §22: a boost is announced once and never edited or taken back.
            'verity_boost_no_update' => ['verity_instant_boosts', 'BEFORE UPDATE', null, 'an instant-win boost is fixed once announced'],
            'verity_boost_no_delete' => ['verity_instant_boosts', 'BEFORE DELETE', null, 'an instant-win boost is never deleted'],
            'verity_comp_method_fixed' => ['verity_competitions', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.draw_method', 'OLD.draw_method')." AND OLD.status <> 'draft'",
                'the draw method is fixed once a competition is published'],
            // An external draw's random number tool (spec §16.2) can change until the close, which seals it with
            // the entry fingerprint: fixed before the pick.
            'verity_comp_tool_sealed' => ['verity_competitions', 'BEFORE UPDATE',
                '('.self::ne($driver, 'NEW.external_tool_name', 'OLD.external_tool_name').' OR '.self::ne($driver, 'NEW.external_tool_url', 'OLD.external_tool_url').')'
                ." AND OLD.status NOT IN ('draft','live','paused')",
                'an external draw\'\'s random number tool is sealed when entries close'],

            'verity_winners_no_delete' => ['verity_winners', 'BEFORE DELETE', null, 'winners can\'\'t be deleted'],
            'verity_winners_fixed' => ['verity_winners', 'BEFORE UPDATE',
                self::ne($driver, 'NEW.competition_id', 'OLD.competition_id').' OR '.self::ne($driver, 'NEW.entry_id', 'OLD.entry_id').' OR '.self::ne($driver, 'NEW.position', 'OLD.position').' OR '.self::ne($driver, 'NEW.type', 'OLD.type')
                .' OR '.self::ne($driver, 'NEW.owner_ref', 'OLD.owner_ref').' OR '.self::ne($driver, 'NEW.prize_value_pence', 'OLD.prize_value_pence').' OR '.self::ne($driver, 'NEW.prize_key', 'OLD.prize_key'),
                'a win can\'\'t be moved to another entry, owner or prize'],
            'verity_winners_valid' => ['verity_winners', 'BEFORE INSERT', implode(' OR ', [
                self::ne($driver, '(SELECT competition_id FROM verity_entries WHERE id = NEW.entry_id)', 'NEW.competition_id'),
                "(NEW.type = 'instant' AND (SELECT instant_ticket_id FROM verity_entries WHERE id = NEW.entry_id) IS NULL)",
                "(NEW.type = 'main' AND ".self::status('NEW')." NOT IN ('closed','drawn'))",
            ]), 'a winner must hold a winning entry in that competition'],
            // One instant win per winning entry, and one end-draw place per entry (the engine never picks one twice).
            'verity_winners_once' => ['verity_winners', 'BEFORE INSERT', 'EXISTS (SELECT 1 FROM verity_winners w WHERE w.entry_id = NEW.entry_id AND w.type = NEW.type)',
                'an entry can only win once'],
            // An R2 replacement stays tied to the redraw that picked it.
            'verity_winners_redraw_fixed' => ['verity_winners', 'BEFORE UPDATE', self::ne($driver, 'NEW.redraw_id', 'OLD.redraw_id'), 'a redraw winner stays tied to its redraw'],

            // Redraws (protocol R2, spec §5.6): what the forfeit committed to never changes, the result is
            // written once, and a done redraw is never run again.
            'verity_redraws_no_delete' => ['verity_redraws', 'BEFORE DELETE', null, 'redraws can\'\'t be deleted'],
            'verity_redraws_fixed' => ['verity_redraws', 'BEFORE UPDATE', implode(' OR ', [
                ...array_map(fn ($col) => self::ne($driver, "NEW.{$col}", "OLD.{$col}"), ['competition_id', 'number', 'protocol', 'forfeited_winner_id', 'forfeited_ticket', 'position',
                    'forfeit_seq', 'forfeit_hash', 'eligible_count', 'eligible_hash', 'scheduled_at', 'beacon_source', 'beacon_planned_round', 'beacon_round', 'beacon_late', 'drand_latest_round', 'ms_since_latest']),
                ...array_map(fn ($col) => "(OLD.{$col} IS NOT NULL AND ".self::ne($driver, "NEW.{$col}", "OLD.{$col}").')', ['schedule_seq', 'beacon_randomness', 'beacon_signature', 'redraw_seed', 'pick_index', 'winning_ticket', 'winner_id', 'drawn_at']),
                "(OLD.status = 'done' AND ".self::ne($driver, 'NEW.status', 'OLD.status').')',
            ]), 'a redraw\'\'s commitment is fixed and its result is written once'],
        ];
    }

    /**
     * SQL that is true when two values differ, NULL included.
     *
     * @param  literal-string  $a
     * @param  literal-string  $b
     * @return literal-string
     */
    private static function ne(string $driver, string $a, string $b): string
    {
        return $driver === 'mysql' ? "NOT ({$a} <=> {$b})" : "{$a} IS NOT {$b}";
    }

    /**
     * The status of the competition a row (NEW or OLD) belongs to.
     *
     * @param  literal-string  $row
     * @return literal-string
     */
    /** Whether the instant-prize additions (spec §17) are installed yet (their migration adds the table and columns). */
    private static function additions(): bool
    {
        return Schema::hasTable('verity_instant_additions') && Schema::hasColumn('verity_instant_tickets', 'addition_id');
    }

    private static function status(string $row): string
    {
        return "(SELECT status FROM verity_competitions WHERE id = {$row}.competition_id)";
    }

    /**
     * An event payload's `to`.
     *
     * @param  literal-string  $col
     * @return literal-string
     */
    private static function jsonTo(string $driver, string $col): string
    {
        return $driver === 'mysql' ? "JSON_UNQUOTE(JSON_EXTRACT({$col}, '$.to'))" : "json_extract({$col}, '$.to')";
    }

    /**
     * A stored datetime in the chain's format (UTC, 2026-11-28T19:59:59Z).
     *
     * @param  literal-string  $col
     * @return literal-string
     */
    private static function iso(string $driver, string $col): string
    {
        return $driver === 'mysql' ? "DATE_FORMAT({$col}, '%Y-%m-%dT%H:%i:%sZ')" : "strftime('%Y-%m-%dT%H:%M:%SZ', {$col})";
    }

    public static function supported(?string $driver = null): bool
    {
        return in_array($driver ?? DB::getDriverName(), ['sqlite', 'mysql', 'mariadb'], true);
    }

    /**
     * Why this database user can't create triggers here, or null if it can (or the driver isn't MySQL/MariaDB).
     *
     * With binary logging on and log_bin_trust_function_creators = 0, MySQL and MariaDB allow CREATE TRIGGER
     * only to a user with SUPER (error 1419). That is MySQL 8.4's default for any user but root.
     */
    public static function triggerBlocker(): ?string
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return null;
        }
        $v = (array) DB::selectOne('SELECT @@log_bin AS log_bin, @@log_bin_trust_function_creators AS trust, CURRENT_USER() AS who');
        $who = (string) ($v['who'] ?? '');

        return self::triggerBlockReason((int) ($v['log_bin'] ?? 0) === 1, (int) ($v['trust'] ?? 0) === 1, self::hasSuper($who), $who);
    }

    /** The rule itself (MySQL error 1419), kept apart from the server so every case is tested. */
    public static function triggerBlockReason(bool $logBin, bool $trustFunctionCreators, bool $super, string $who): ?string
    {
        if (! $logBin || $trustFunctionCreators || $super) {
            return null;
        }

        return "Binary logging is on (log_bin = 1), log_bin_trust_function_creators = 0 and the database user {$who} "
            .'does not have SUPER, so MySQL refuses CREATE TRIGGER (error 1419) and the integrity guards cannot be installed. '
            .'Fix one of: (1) as a database administrator, SET PERSIST log_bin_trust_function_creators = 1 '
            .'(MariaDB: SET GLOBAL and the server config; a managed database: its parameter group), '
            .'or (2) run php artisan migrate as a user with SUPER. Then migrate again. See INTEGRATION.md §1.';
    }

    /** Refuse before anything is created or dropped, rather than leave tables (or a reinstall) without guards. */
    public static function assertInstallable(): void
    {
        if (($why = self::triggerBlocker()) !== null) {
            throw new \RuntimeException("Verity: {$why} Nothing was created or changed.");
        }
    }

    /** Whether the current MySQL/MariaDB account holds SUPER globally (directly, by ALL PRIVILEGES, or by an active role). */
    private static function hasSuper(string $who): bool
    {
        $at = strrpos($who, '@');
        $grantee = $at === false ? "'{$who}'" : "'".substr($who, 0, $at)."'@'".substr($who, $at + 1)."'";
        if (DB::select("SELECT 1 FROM information_schema.USER_PRIVILEGES WHERE GRANTEE = ? AND PRIVILEGE_TYPE = 'SUPER' LIMIT 1", [$grantee]) !== []) {
            return true;
        }
        foreach (DB::select('SHOW GRANTS') as $row) {
            $grant = (string) (array_values((array) $row)[0] ?? '');
            if (preg_match('/^GRANT (.+?) ON \*\.\* TO /', $grant, $m) && preg_match('/\b(ALL PRIVILEGES|SUPER)\b/', $m[1])) {
                return true;
            }
        }

        return false;
    }

    public static function install(): void
    {
        $driver = DB::getDriverName() === 'mariadb' ? 'mysql' : DB::getDriverName();
        if (! self::supported($driver)) {
            return;
        }
        self::assertInstallable();
        self::drop();
        foreach (self::rules($driver) as $name => [$table, $event, $when, $message]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            // A guard on a column a later migration adds is installed by that migration.
            if (isset(self::NEEDS_COLUMN[$name]) && ! Schema::hasColumn($table, self::NEEDS_COLUMN[$name])) {
                continue;
            }
            $msg = self::MESSAGE.': '.$message.'.';
            if ($driver === 'sqlite') {
                $sql = "CREATE TRIGGER {$name} {$event} ON {$table} FOR EACH ROW".($when ? " WHEN {$when}" : '')
                    ." BEGIN SELECT RAISE(ABORT, '{$msg}'); END";
            } else {
                $signal = "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$msg}'";
                $sql = "CREATE TRIGGER {$name} {$event} ON {$table} FOR EACH ROW ".($when ? "BEGIN IF {$when} THEN {$signal}; END IF; END" : $signal);
            }
            DB::unprepared($sql);
        }
    }

    public static function drop(): void
    {
        if (! self::supported()) {
            return;
        }
        foreach (array_keys(self::rules('sqlite')) as $name) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        }
    }

    /**
     * Names of the guards that are missing from the database (empty = all in place).
     *
     * @return array<int, string>
     */
    public static function missing(): array
    {
        $driver = DB::getDriverName();
        if (! self::supported($driver)) {
            return array_keys(self::rules('sqlite'));
        }
        $have = $driver === 'sqlite'
            ? DB::table('sqlite_master')->where('type', 'trigger')->pluck('name')->all()
            : collect(DB::select('SHOW TRIGGERS'))->pluck('Trigger')->all();

        return array_values(array_diff(array_keys(self::rules('sqlite')), $have));
    }
}
