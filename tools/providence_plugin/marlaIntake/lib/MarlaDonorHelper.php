<?php
/**
 * Shared donor/entity contact resolution and lot relationship syncing for both
 * the standalone MARLA Intake screen and Providence's regular ObjectLotEditor.
 */
class MarlaDonorHelper {
	public static function norm(string $s) : string {
		return trim(preg_replace('/\s+/u', ' ', $s));
	}

	private static function rows(Db $db, string $sql, array $params = []) : array {
		$qr = $db->query($sql, $params);
		$out = [];
		while ($qr->nextRow()) { $out[] = $qr->getRow(); }
		return $out;
	}

	/** All non-deleted Individual / Organization entities with Donor PII attributes. */
	public static function donorAutocompleteRows(Db $db) : array {
		return self::rows($db, "
			SELECT e.entity_id, el.displayname name, li.idno type,
			       COALESCE(MAX(CASE WHEN me.element_code = 'donor_email' THEN v.value_longtext1 END), '') email,
			       COALESCE(MAX(CASE WHEN me.element_code = 'donor_phone_primary' THEN v.value_longtext1 END), '') phone1,
			       COALESCE(MAX(CASE WHEN me.element_code = 'donor_phone_secondary' THEN v.value_longtext1 END), '') phone2
			FROM ca_entities e
			JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
			JOIN ca_list_items li ON li.item_id = e.type_id AND li.idno IN ('individual', 'organization')
			LEFT JOIN ca_attributes a ON a.table_num = 20 AND a.row_id = e.entity_id
			LEFT JOIN ca_metadata_elements me ON me.element_id = a.element_id
			  AND me.element_code IN ('donor_email', 'donor_phone_primary', 'donor_phone_secondary')
			LEFT JOIN ca_attribute_values v ON v.attribute_id = a.attribute_id AND v.element_id = me.element_id
			WHERE e.deleted = 0
			GROUP BY e.entity_id, el.displayname, li.idno
			ORDER BY CASE WHEN li.idno = 'individual' THEN 0 ELSE 1 END, el.displayname");
	}

	/**
	 * Find or create an entity by display name + type_id, setting/updating donor contact
	 * fields when supplied (or clearing them if $clear_missing is true).
	 */
	public static function resolveOrUpdateDonor(
		Db $db,
		string $name,
		int $type_id,
		bool $is_person,
		?Transaction $trans,
		?string &$error,
		bool &$was_new = false,
		array $contact = [],
		bool $clear_missing = false
	) : ?int {
		$entity_id = null;
		foreach (self::rows($db, "
			SELECT e.entity_id FROM ca_entities e
			JOIN ca_entity_labels l ON l.entity_id = e.entity_id AND l.is_preferred = 1
			WHERE e.deleted = 0 AND e.type_id = ? AND l.displayname = ? LIMIT 1", [$type_id, $name]) as $r) {
			$entity_id = (int)$r['entity_id'];
			break;
		}
		$contact_map = [
			'donor_email' => trim((string)($contact['email'] ?? '')),
			'donor_phone_primary' => trim((string)($contact['phone1'] ?? '')),
			'donor_phone_secondary' => trim((string)($contact['phone2'] ?? '')),
		];
		if ($entity_id) {
			$has_contact = array_filter($contact_map, 'strlen');
			if ($has_contact || $clear_missing) {
				$t = new ca_entities($entity_id);
				if ($trans) { $t->setTransaction($trans); }
				$t->setMode(ACCESS_WRITE);
				foreach ($contact_map as $code => $val) {
					if ($val !== '') {
						$t->replaceAttribute([$code => $val], $code);
					} elseif ($clear_missing) {
						$t->removeAttributes($code);
					}
				}
				$t->update();
				if ($t->numErrors()) { $error = join(' ', $t->getErrors()); return null; }
				$db->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 20 AND row_id = ? AND (value_source IS NULL OR value_source = '')", [$entity_id]);
			}
			return $entity_id;
		}

		$was_new = true;
		$slug = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_') ?: 'unnamed';
		$idno = 'donor_' . $slug;
		for ($n = 2; self::rows($db, "SELECT 1 FROM ca_entities WHERE idno = ? AND deleted = 0", [$idno]); $n++) {
			$idno = 'donor_' . $slug . '_' . $n;
		}
		$t = new ca_entities();
		if ($trans) { $t->setTransaction($trans); }
		$t->setMode(ACCESS_WRITE);
		$t->set(['type_id' => $type_id, 'idno' => $idno, 'status' => 0, 'access' => 0]);
		$t->insert();
		if (!$t->numErrors()) {
			if ($is_person) {
				$parts = preg_split('/\s+/u', $name);
				$surname = array_pop($parts);
				$label = ['forename' => join(' ', $parts), 'surname' => $surname, 'displayname' => $name];
			} else {
				$label = ['forename' => '', 'surname' => $name, 'displayname' => $name];
			}
			$t->addLabel($label, ca_locales::getDefaultCataloguingLocaleID(), null, true);
			foreach ($contact_map as $code => $val) {
				if ($val !== '') { $t->addAttribute([$code => $val], $code); }
			}
			$t->update();
		}
		if ($t->numErrors()) { $error = join(' ', $t->getErrors()); return null; }
		$new_id = (int)$t->getPrimaryKey();
		$db->query("UPDATE ca_attributes SET value_source = 'internal' WHERE table_num = 20 AND row_id = ? AND (value_source IS NULL OR value_source = '')", [$new_id]);
		return $new_id;
	}

	/** Current Donor 1 (with contact info), Donor 2 list, and On Behalf Of for an existing lot. */
	public static function loadLotDonorState(Db $db, int $lot_id) : array {
		$empty = [
			'donor1' => ['entity_id' => 0, 'name' => '', 'type' => 'individual', 'email' => '', 'phone1' => '', 'phone2' => ''],
			'codonors' => [],
			'donor2_names' => '',
			'donor2_type' => 'individual',
			'on_behalf' => ['entity_id' => 0, 'name' => '', 'type' => 'individual'],
		];
		if ($lot_id <= 0) { return $empty; }

		$rels = self::rows($db, "
			SELECT x.relation_id, e.entity_id, el.displayname name, li.idno type, rt.type_code rel_type
			FROM ca_object_lots_x_entities x
			JOIN ca_entities e ON e.entity_id = x.entity_id AND e.deleted = 0
			JOIN ca_entity_labels el ON el.entity_id = e.entity_id AND el.is_preferred = 1
			JOIN ca_list_items li ON li.item_id = e.type_id
			JOIN ca_relationship_types rt ON rt.type_id = x.type_id
			WHERE x.lot_id = ?
			ORDER BY x.`rank` ASC, x.relation_id ASC", [$lot_id]);

		$co_donors = [];
		foreach ($rels as $r) {
			if ($r['rel_type'] === 'donor') {
				if (!$empty['donor1']['entity_id']) {
					$t_ent = new ca_entities((int)$r['entity_id']);
					$empty['donor1'] = [
						'entity_id' => (int)$r['entity_id'],
						'name' => $r['name'],
						'type' => $r['type'] ?: 'individual',
						'email' => (string)$t_ent->get('ca_entities.donor_email'),
						'phone1' => (string)$t_ent->get('ca_entities.donor_phone_primary'),
						'phone2' => (string)$t_ent->get('ca_entities.donor_phone_secondary'),
					];
				} else {
					$co_donors[] = $r;
				}
			} elseif ($r['rel_type'] === 'on_behalf_of' && !$empty['on_behalf']['entity_id']) {
				$empty['on_behalf'] = [
					'entity_id' => (int)$r['entity_id'],
					'name' => $r['name'],
					'type' => $r['type'] ?: 'organization',
				];
			}
		}
		if ($co_donors) {
			$empty['codonors'] = array_map(function ($r) {
				return [
					'entity_id' => (int)$r['entity_id'],
					'name' => $r['name'],
					'type' => $r['type'] ?: 'individual',
				];
			}, $co_donors);
			$empty['donor2_names'] = join(', ', array_column($co_donors, 'name'));
			$empty['donor2_type'] = $co_donors[0]['type'] ?: 'individual';
		}
		return $empty;
	}

	/**
	 * Sync Donor 1 (with email/phone1/phone2), Donor 2 co-donors, and On Behalf Of relationships
	 * onto a loaded ca_object_lots record.
	 */
	public static function syncLotEntities(
		ca_object_lots $t_lot,
		array $spec,
		Db $db,
		?Transaction $trans = null,
		bool $sync_removals = false,
		?string &$error = null,
		array &$donor_info = []
	) : bool {
		$lot_id = (int)$t_lot->getPrimaryKey();
		if (!$lot_id) { $error = 'Lot must be saved before linking donors.'; return false; }

		$donor1 = self::norm((string)($spec['donor'] ?? ''));
		$donor2 = self::norm((string)($spec['donor2'] ?? ''));
		$on_behalf = self::norm((string)($spec['on_behalf'] ?? ''));

		$desired_donor_ids = [];
		$desired_ob_ids = [];
		$linked_names = [];

		if ($donor1 !== '') {
			$was_new = false;
			$contact = [
				'email' => $spec['donor_email'] ?? '',
				'phone1' => $spec['donor_phone1'] ?? '',
				'phone2' => $spec['donor_phone2'] ?? '',
			];
			$eid = self::resolveOrUpdateDonor(
				$db, $donor1, (int)$spec['donor_type'], !empty($spec['donor_is_person']),
				$trans, $error, $was_new, $contact, $sync_removals
			);
			if (!$eid) { $error = $error ?: 'Donor 1 could not be created.'; return false; }
			$desired_donor_ids[] = $eid;
			$linked_names[] = $donor1;
			$donor_info = [
				'entity_id' => $eid,
				'name' => $donor1,
				'type' => !empty($spec['donor_is_person']) ? 'individual' : 'organization',
				'email' => trim((string)$contact['email']),
				'phone1' => trim((string)$contact['phone1']),
				'phone2' => trim((string)$contact['phone2']),
				'new' => $was_new,
			];
		}

		$seen = $donor1 !== '' ? [strtolower($donor1) => true] : [];
		if (!empty($spec['codonors']) && is_array($spec['codonors'])) {
			foreach ($spec['codonors'] as $co) {
				$co_name = self::norm((string)($co['name'] ?? ''));
				if ($co_name === '' || isset($seen[strtolower($co_name)])) { continue; }
				$seen[strtolower($co_name)] = true;
				$co_new = false;
				$co_id = self::resolveOrUpdateDonor(
					$db, $co_name, (int)$co['type'], !empty($co['is_person']),
					$trans, $error, $co_new
				);
				if (!$co_id) { $error = $error ?: 'Co-donor could not be created.'; return false; }
				$desired_donor_ids[] = $co_id;
				$linked_names[] = $co_name;
			}
		} elseif ($donor2 !== '') {
			foreach (array_filter(array_map('trim', preg_split('/\s*[,;]\s*/', $donor2))) as $co_name) {
				$co_name = self::norm($co_name);
				if ($co_name === '' || isset($seen[strtolower($co_name)])) { continue; }
				$seen[strtolower($co_name)] = true;
				$co_new = false;
				$co_id = self::resolveOrUpdateDonor(
					$db, $co_name, (int)$spec['donor2_type'], !empty($spec['donor2_is_person']),
					$trans, $error, $co_new
				);
				if (!$co_id) { $error = $error ?: 'Donor 2 could not be created.'; return false; }
				$desired_donor_ids[] = $co_id;
				$linked_names[] = $co_name;
			}
		}

		if ($on_behalf !== '') {
			$ob_new = false;
			$ob_id = self::resolveOrUpdateDonor(
				$db, $on_behalf, (int)$spec['on_behalf_type'], !empty($spec['on_behalf_is_person']),
				$trans, $error, $ob_new
			);
			if (!$ob_id) { $error = $error ?: '"On behalf of" entity could not be created.'; return false; }
			$desired_ob_ids[] = $ob_id;
			$linked_names[] = $on_behalf;
		}

		$existing = self::rows($db, "
			SELECT x.relation_id, x.entity_id, rt.type_code rel_type
			FROM ca_object_lots_x_entities x
			JOIN ca_relationship_types rt ON rt.type_id = x.type_id
			WHERE x.lot_id = ? AND rt.type_code IN ('donor', 'on_behalf_of')", [$lot_id]);

		$has_donor = [];
		$has_ob = [];
		foreach ($existing as $ex) {
			$eid = (int)$ex['entity_id'];
			$rid = (int)$ex['relation_id'];
			if ($ex['rel_type'] === 'donor') {
				if ($sync_removals && !in_array($eid, $desired_donor_ids, true)) {
					$t_rel = new ca_object_lots_x_entities($rid);
					if ($t_rel->isLoaded()) {
						if ($trans) { $t_rel->setTransaction($trans); }
						$t_rel->setMode(ACCESS_WRITE);
						$t_rel->delete(true);
					}
				} else {
					$has_donor[$eid] = true;
				}
			} elseif ($ex['rel_type'] === 'on_behalf_of') {
				if ($sync_removals && !in_array($eid, $desired_ob_ids, true)) {
					$t_rel = new ca_object_lots_x_entities($rid);
					if ($t_rel->isLoaded()) {
						if ($trans) { $t_rel->setTransaction($trans); }
						$t_rel->setMode(ACCESS_WRITE);
						$t_rel->delete(true);
					}
				} else {
					$has_ob[$eid] = true;
				}
			}
		}

		foreach ($desired_donor_ids as $eid) {
			if (!isset($has_donor[$eid])) { $t_lot->addRelationship('ca_entities', $eid, 'donor'); }
		}
		foreach ($desired_ob_ids as $eid) {
			if (!isset($has_ob[$eid])) { $t_lot->addRelationship('ca_entities', $eid, 'on_behalf_of'); }
		}
		if ($linked_names) { $donor_info['all_names'] = join(', ', array_unique($linked_names)); }
		if ($t_lot->numErrors()) { $error = join('; ', $t_lot->getErrors()); return false; }
		return true;
	}
}
