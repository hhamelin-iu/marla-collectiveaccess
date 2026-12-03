<?php
/**
 * Which Works the public catalog lists as Playable Works.
 *
 * A Work is listed when the lab holds it on a release: an artifact of type Game Release or Tabletop
 * Game, a content part (such as the Super NES Classic's System part, which carries its built-in
 * games), or a compilation Work that is itself held that way. A Work whose only holdings are other
 * things (a console, a controller, a candy tin, a guidebook) is not a playable work, so it is taken
 * off the public site (access 0). Its artifacts stay public.
 *
 * Only ever hides. A Work with no holdings yet is left alone (it may have just been created from the
 * quick-add box; lint check REL-06 catches ghosts). If a hidden Work later gains a release, the
 * staff panel says so and lint flags it, and a person sets it public again.
 */
class MarlaWorkVisibility {
	const RELEASE_TYPES = ['game_release', 'tabletop_game', 'part_a_content'];

	/** SQL: Works (alias w) that have at least one holding but none of them is a release. */
	private static function notPlayableSql() : string {
		$types = "'" . join("','", self::RELEASE_TYPES) . "'";
		$held_on_release = "SELECT x.occurrence_id FROM ca_objects_x_occurrences x
			JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0
			JOIN ca_list_items t ON t.item_id = o.type_id AND t.idno IN ({$types})";
		return "w.deleted = 0
			AND EXISTS (SELECT 1 FROM ca_objects_x_occurrences hx JOIN ca_objects ho ON ho.object_id = hx.object_id AND ho.deleted = 0 WHERE hx.occurrence_id = w.occurrence_id)
			AND w.occurrence_id NOT IN ({$held_on_release})
			AND NOT EXISTS (SELECT 1 FROM ca_occurrences_x_occurrences pk
				JOIN ca_relationship_types rt ON rt.type_id = pk.type_id AND rt.type_code = 'package_contains_work'
				WHERE pk.occurrence_right_id = w.occurrence_id AND pk.occurrence_left_id IN ({$held_on_release}))";
	}

	/** Public Works that should not be listed: [occurrence_id => title]. */
	public static function toHide() : array {
		$qr = (new Db())->query("
			SELECT w.occurrence_id, l.name FROM ca_occurrences w
			LEFT JOIN ca_occurrence_labels l ON l.occurrence_id = w.occurrence_id AND l.is_preferred = 1
			WHERE w.access <> 0 AND " . self::notPlayableSql() . " ORDER BY l.name");
		$out = [];
		while ($qr->nextRow()) { $out[(int)$qr->get('occurrence_id')] = (string)$qr->get('name'); }
		return $out;
	}

	/** Take those Works off the public site. Returns what changed: [occurrence_id => title]. */
	public static function hideNonPlayable() : array {
		$hide = self::toHide();
		if ($hide) {
			(new Db())->query("UPDATE ca_occurrences SET access = 0 WHERE occurrence_id IN (?)", [array_keys($hide)]);
		}
		return $hide;
	}

	/** Is this Work hidden from the public site even though the lab holds it on a release? */
	public static function hiddenButPlayable(int $work_id) : bool {
		$qr = (new Db())->query("SELECT w.access FROM ca_occurrences w WHERE w.occurrence_id = ? AND w.deleted = 0 AND NOT (" . self::notPlayableSql() . ")", [$work_id]);
		return $qr->nextRow() && (int)$qr->get('access') === 0
			&& (new Db())->query("SELECT 1 FROM ca_objects_x_occurrences x JOIN ca_objects o ON o.object_id = x.object_id AND o.deleted = 0 WHERE x.occurrence_id = ?", [$work_id])->nextRow();
	}

	/** Is this Work off the public site because it isn't held on a release? */
	public static function isNonPlayable(int $work_id) : bool {
		return (new Db())->query("SELECT 1 FROM ca_occurrences w WHERE w.occurrence_id = ? AND " . self::notPlayableSql(), [$work_id])->nextRow();
	}
}
