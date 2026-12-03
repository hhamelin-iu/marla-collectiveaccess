<?php
/**
 * IGDB and SteamGridDB lookups for MARLA Intake.
 *
 * API keys are read from /var/www/marla_secrets.json, outside the web root. That file
 * is written by tools/deploy_providence_config.sh from the gitignored
 * tools/enrichment_config.json and is never committed.
 */
class MarlaGameSources {
	const SECRETS_FILE = '/var/www/marla_secrets.json';
	const IGDB_URL = 'https://api.igdb.com/v4';
	const SGDB_URL = 'https://www.steamgriddb.com/api/v2';

	const IGDB_FIELDS = 'id,slug,name,summary,storyline,first_release_date,game_type,parent_game,version_parent,total_rating_count,cover.image_id,
		involved_companies.developer,involved_companies.publisher,involved_companies.company.name,
		platforms.id,platforms.name,alternative_names.name';

	// IGDB game_type values hidden from search: mods, seasons, forks, packs, updates.
	const HIDDEN_GAME_TYPES = [5, 7, 12, 13, 14];
	const GAME_TYPE_LABELS = [1 => 'DLC', 2 => 'Expansion', 3 => 'Bundle', 4 => 'Standalone expansion',
		6 => 'Episode', 8 => 'Remake', 9 => 'Remaster', 10 => 'Expanded edition', 11 => 'Port'];

	private $secrets = [];
	private $platform_map = [];	// IGDB platform id => MARLA marla_platforms item_id

	public function __construct(string $platform_map_file) {
		if (is_readable(self::SECRETS_FILE)) {
			$this->secrets = json_decode(file_get_contents(self::SECRETS_FILE), true) ?: [];
		}
		foreach (json_decode(file_get_contents($platform_map_file), true) ?: [] as $igdb_id => $info) {
			$this->platform_map[(int)$igdb_id] = (int)$info['marla_item_id'];
		}
	}

	public function haveIGDB() : bool {
		return !empty($this->secrets['twitch_client_id']) && !empty($this->secrets['twitch_client_secret']);
	}

	public function haveSteamGridDB() : bool {
		return !empty($this->secrets['steamgriddb_api_key']);
	}

	private function http(string $method, string $url, array $headers, ?string $body = null) : ?array {
		$c = curl_init($url);
		curl_setopt_array($c, [
			CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method,
			CURLOPT_HTTPHEADER => $headers,
		]);
		if ($body !== null) { curl_setopt($c, CURLOPT_POSTFIELDS, $body); }
		$out = curl_exec($c);
		$code = curl_getinfo($c, CURLINFO_HTTP_CODE);
		curl_close($c);
		if ($out === false || $code < 200 || $code >= 300) { return null; }
		$data = json_decode($out, true);
		return is_array($data) ? $data : null;
	}

	private function igdbToken() : ?string {
		$cached = PersistentCache::fetch('igdb_token', 'marla_intake');
		if (is_array($cached) && ($cached['expires'] ?? 0) > time() + 60) { return $cached['token']; }
		$q = http_build_query(['client_id' => $this->secrets['twitch_client_id'],
			'client_secret' => $this->secrets['twitch_client_secret'], 'grant_type' => 'client_credentials']);
		$r = $this->http('POST', "https://id.twitch.tv/oauth2/token?{$q}", []);
		if (!$r || empty($r['access_token'])) { return null; }
		PersistentCache::save('igdb_token', ['token' => $r['access_token'], 'expires' => time() + (int)$r['expires_in']], 'marla_intake');
		return $r['access_token'];
	}

	private function igdb(string $endpoint, string $body) : array {
		if (!$this->haveIGDB() || !($token = $this->igdbToken())) { return []; }
		return $this->http('POST', self::IGDB_URL . "/{$endpoint}", [
			'Client-ID: ' . $this->secrets['twitch_client_id'], "Authorization: Bearer {$token}", 'Content-Type: text/plain',
		], $body) ?? [];
	}

	public function searchGames(string $text, int $limit = 10) : array {
		$safe = str_replace(['\\', '"'], ['', '\\"'], $text);
		$hidden = join(',', self::HIDDEN_GAME_TYPES);
		$games = array_map([$this, 'normalize'], $this->igdb('games', "search \"{$safe}\"; fields " . self::IGDB_FIELDS . "; where game_type != ({$hidden}); limit 25;"));

		// IGDB's own order often puts ports and bundles first. Rank: exact title, then
		// not a port or bundle, then how well known the record is (IGDB rating count).
		$norm = function ($t) { return preg_replace('/[^a-z0-9]+/', '', mb_strtolower($t)); };
		$want = $norm($text);
		foreach ($games as $i => &$g) {
			$g['_rank'] = [$norm($g['title']) === $want ? 1 : 0, in_array($g['game_type'], [3, 11]) ? 0 : 1, $g['popularity'], -$i];
		}
		unset($g);
		usort($games, function ($a, $b) { return $b['_rank'] <=> $a['_rank']; });
		$games = array_map(function ($g) { unset($g['_rank']); return $g; }, array_slice($games, 0, $limit));
		return $this->addSameWorkChildren($games);
	}

	public function getGame(int $igdb_id) : ?array {
		$games = $this->igdb('games', "fields " . self::IGDB_FIELDS . "; where id = {$igdb_id};");
		return $games ? $this->addSameWorkChildren([$this->normalize($games[0])])[0] : null;
	}

	public function getGameBySlug(string $slug) : ?array {
		$safe = str_replace(['\\', '"'], ['', '\\"'], $slug);
		$games = $this->igdb('games', "fields " . self::IGDB_FIELDS . "; where slug = \"{$safe}\"; limit 1;");
		return $games ? $this->addSameWorkChildren([$this->normalize($games[0])])[0] : null;
	}

	/** Parent of an IGDB record within the same Work: a port or expanded edition's parent game, or a version's parent. */
	private static function sameWorkParent(array $r) : ?int {
		if (!empty($r['version_parent'])) { return (int)$r['version_parent']; }
		if (in_array((int)($r['game_type'] ?? 0), [10, 11]) && !empty($r['parent_game'])) { return (int)$r['parent_game']; }
		return null;
	}

	/**
	 * Sets same_work_ids to every IGDB record of the same Work: walk up through ports,
	 * expanded editions and versions to the original, then collect everything below it.
	 * IGDB chains these (Chrono Trigger: 1995 SNES <- 1999 PS1 <- 2008 DS), and the
	 * catalog may hold the game under any link of the chain. Remakes and remasters
	 * branch off as separate Works.
	 */
	private function addSameWorkChildren(array $games) : array {
		if (!$games) { return $games; }
		$fields = 'fields id,game_type,parent_game,version_parent;';
		$rec = [];
		$want = array_column($games, 'igdb_id');
		for ($depth = 0; $want && $depth < 5; $depth++) {
			$fetched = $this->igdb('games', "{$fields} where id = (" . join(',', $want) . "); limit 500;");
			$want = [];
			foreach ($fetched as $r) {
				$rec[(int)$r['id']] = $r;
				if (($up = self::sameWorkParent($r)) && !isset($rec[$up])) { $want[] = $up; }
			}
			$want = array_values(array_unique($want));
		}
		$root = function ($id) use ($rec) {
			for ($i = 0; $i < 6 && isset($rec[$id]) && ($up = self::sameWorkParent($rec[$id])); $i++) { $id = $up; }
			return $id;
		};
		$roots = array_values(array_unique(array_map($root, array_column($games, 'igdb_id'))));
		$children = [];	// parent id => child ids
		$frontier = $roots;
		for ($depth = 0; $frontier && $depth < 5; $depth++) {
			$ids = join(',', $frontier);
			$found = $this->igdb('games', "{$fields} where (parent_game = ({$ids}) & game_type = (10,11)) | version_parent = ({$ids}); limit 500;");
			$frontier = [];
			foreach ($found as $r) {
				$id = (int)$r['id'];
				if (isset($rec[$id]) && in_array($id, $children[self::sameWorkParent($r)] ?? [])) { continue; }
				$rec[$id] = $r;
				$children[self::sameWorkParent($r)][] = $id;
				$frontier[] = $id;
			}
		}
		$tree = function ($id) use ($children) {
			$out = [$id];
			for ($i = 0; $i < count($out) && $i < 200; $i++) {
				foreach ($children[$out[$i]] ?? [] as $c) { if (!in_array($c, $out)) { $out[] = $c; } }
			}
			return $out;
		};
		foreach ($games as &$g) {
			$g['same_work_ids'] = array_values(array_unique(array_merge($g['same_work_ids'], $tree($root($g['igdb_id'])))));
		}
		return $games;
	}

	public static function coverUrl(string $image_id, string $size) : string {
		return "https://images.igdb.com/igdb/image/upload/{$size}/{$image_id}.jpg";
	}

	public function normalize(array $g) : array {
		$devs = $pubs = [];
		foreach ($g['involved_companies'] ?? [] as $ic) {
			if (!($name = $ic['company']['name'] ?? null)) { continue; }
			if (!empty($ic['developer']) && !in_array($name, $devs)) { $devs[] = $name; }
			if (!empty($ic['publisher']) && !in_array($name, $pubs)) { $pubs[] = $name; }
		}
		$platforms = [];
		foreach ($g['platforms'] ?? [] as $p) {
			$platforms[] = ['igdb_id' => (int)$p['id'], 'name' => $p['name'] ?? '', 'marla_item_id' => $this->platform_map[(int)$p['id']] ?? null];
		}
		$date = !empty($g['first_release_date']) ? gmdate('Y-m-d', (int)$g['first_release_date']) : null;
		$type = (int)($g['game_type'] ?? 0);
		$image_id = $g['cover']['image_id'] ?? null;
		$alt = array_values(array_unique(array_filter(array_map(function ($a) { return trim($a['name'] ?? ''); }, $g['alternative_names'] ?? []))));
		return [
			'igdb_id' => (int)$g['id'],
			'title' => $g['name'] ?? '',
			'release_date' => $date,
			'year' => $date ? substr($date, 0, 4) : '',
			'summary' => $g['summary'] ?? ($g['storyline'] ?? ''),
			'developers' => $devs,
			'publishers' => $pubs,
			'platforms' => $platforms,
			'alternative_names' => $alt,
			'game_type' => $type,
			'game_type_label' => self::GAME_TYPE_LABELS[$type] ?? '',
			'popularity' => (int)($g['total_rating_count'] ?? 0),
			// IGDB records that are the same Work as this one: a port or expanded edition
			// belongs to its parent game, an edition to its version parent. Remakes,
			// remasters and expansions are separate Works.
			'same_work_ids' => array_values(array_unique(array_filter([
				(int)$g['id'],
				in_array($type, [10, 11]) ? (int)($g['parent_game'] ?? 0) : 0,
				(int)($g['version_parent'] ?? 0),
			]))),
			'cover_thumb' => $image_id ? self::coverUrl($image_id, 't_cover_big') : '',
			'cover_full' => $image_id ? self::coverUrl($image_id, 't_1080p') : '',
			'slug' => $g['slug'] ?? '',
			'url' => 'https://www.igdb.com/games/' . (!empty($g['slug']) ? $g['slug'] : (int)$g['id']),
		];
	}

	private function sgdb(string $path, array $params = []) : ?array {
		if (!$this->haveSteamGridDB()) { return null; }
		$url = self::SGDB_URL . $path . ($params ? '?' . http_build_query($params) : '');
		$r = $this->http('GET', $url, ['Authorization: Bearer ' . $this->secrets['steamgriddb_api_key']]);
		return ($r && !empty($r['success'])) ? $r['data'] : null;
	}

	/** SteamGridDB games matching a title, best first. */
	public function steamGridGames(string $title, int $limit = 5) : array {
		$games = $this->sgdb('/search/autocomplete/' . rawurlencode($title)) ?? [];
		return array_map(function ($g) {
			return ['id' => (int)$g['id'], 'name' => $g['name'] ?? '',
				'year' => !empty($g['release_date']) ? gmdate('Y', (int)$g['release_date']) : ''];
		}, array_slice($games, 0, $limit));
	}

	/** 600x900 static posters for one SteamGridDB game. */
	public function steamGridPosters(int $game_id, int $limit = 12) : array {
		$grids = $this->sgdb("/grids/game/{$game_id}", ['dimensions' => '600x900', 'types' => 'static']) ?? [];
		return array_map(function ($g) {
			return ['url' => $g['url'], 'thumb' => $g['thumb'] ?? $g['url'], 'score' => $g['score'] ?? 0,
				'author' => $g['author']['name'] ?? ''];
		}, array_slice($grids, 0, $limit));
	}

	/** Cover downloads are accepted from IGDB, SteamGridDB, and Open Library CDNs. */
	public static function isAllowedImageUrl(string $url) : bool {
		$host = parse_url($url, PHP_URL_HOST);
		return (parse_url($url, PHP_URL_SCHEME) === 'https') && in_array($host, ['images.igdb.com', 'cdn2.steamgriddb.com', 'covers.openlibrary.org'], true);
	}

	public static function download(string $url) : ?string {
		if (!self::isAllowedImageUrl($url)) { return null; }
		$path = tempnam(sys_get_temp_dir(), 'marla_cover_') . (preg_match('/\.png$/i', $url) ? '.png' : '.jpg');
		$fh = fopen($path, 'wb');
		$c = curl_init($url);
		curl_setopt_array($c, [CURLOPT_FILE => $fh, CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => true]);
		$ok = curl_exec($c) && curl_getinfo($c, CURLINFO_HTTP_CODE) === 200;
		curl_close($c);
		fclose($fh);
		if (!$ok || filesize($path) === 0) { @unlink($path); return null; }
		return $path;
	}

	/**
	 * UPC / EAN barcode lookup via UPCitemdb.
	 * Returns ['barcode' => ..., 'title' => ..., 'description' => ..., 'brand' => ..., 'images' => ...] or [].
	 */
	public function searchByBarcode(string $barcode) : array {
		$clean = preg_replace('/[^0-9]/', '', $barcode);
		if (strlen($clean) < 8 || strlen($clean) > 14) { return []; }
		$cands = [$clean];
		if (strlen($clean) === 14) {
			$cands[] = substr($clean, -12);
			$cands[] = substr($clean, -13);
			$cands[] = ltrim($clean, '0');
		} elseif ($clean[0] === '0') {
			$cands[] = ltrim($clean, '0');
		} elseif (strlen($clean) === 12) {
			$cands[] = '0' . $clean;
		}
		$cands = array_values(array_unique(array_filter($cands)));
		foreach ($cands as $c) {
			$url = 'https://api.upcitemdb.com/prod/trial/lookup?upc=' . rawurlencode($c);
			$r = $this->http('GET', $url, ['User-Agent: MARLA-Intake/1.0']);
			if ($r && !empty($r['items'][0]['title'])) {
				$item = $r['items'][0];
				$canonical_barcode = (strlen($clean) === 14 && substr($clean, 0, 2) === '00') ? substr($clean, -12) : (!empty($item['upc']) ? $item['upc'] : $clean);
				$raw_title = trim($item['title'] ?? '');
				$raw_desc = trim($item['description'] ?? '');
				$plat = self::detectBarcodePlatform($raw_title) ?: self::detectBarcodePlatform($raw_desc);
				return [
					'barcode' => $canonical_barcode,
					'title' => $raw_title,
					'description' => $raw_desc,
					'brand' => trim($item['brand'] ?? ''),
					'category' => trim($item['category'] ?? ''),
					'platform' => $plat,
					'images' => $item['images'] ?? [],
				];
			}
		}
		return [];
	}

	/**
	 * Detects the target video game platform from retail barcode product title or description.
	 */
	public static function detectBarcodePlatform(string $text) : ?string {
		if (!$text) { return null; }
		$patterns = [
			'/\b(?:Nintendo\s+Switch\s+2|Switch\s+2)\b/i' => 'Nintendo Switch 2',
			'/\b(?:Nintendo\s+Switch|Switch|SWI)\b/i' => 'Nintendo Switch',
			'/\b(?:Nintendo\s+Wii\s+U|Wii\s*U)\b/i' => 'Wii U',
			'/\b(?:Nintendo\s+Wii|Wii)\b/i' => 'Wii',
			'/\b(?:New\s+Nintendo\s+3DS)\b/i' => 'New Nintendo 3DS',
			'/\b(?:Nintendo\s+3DS|3DS)\b/i' => 'Nintendo 3DS',
			'/\b(?:Nintendo\s+DS|NDS|\bDS\b)/i' => 'Nintendo DS',
			'/\b(?:Nintendo\s+GameCube|GameCube|NGC)\b/i' => 'GameCube',
			'/\b(?:Nintendo\s+64|N64)\b/i' => 'Nintendo 64',
			'/\b(?:Super\s+Nintendo|SNES)\b/i' => 'SNES',
			'/\b(?:Nintendo\s+Entertainment\s+System|NES)\b/i' => 'NES',
			'/\b(?:Game\s*Boy\s+Advance|GBA)\b/i' => 'Game Boy Advance',
			'/\b(?:Game\s*Boy\s+Color|GBC)\b/i' => 'Game Boy Color',
			'/\b(?:Game\s*Boy)\b/i' => 'Game Boy',
			'/\b(?:Virtual\s+Boy)\b/i' => 'Virtual Boy',
			'/\b(?:PlayStation\s+5|PS5)\b/i' => 'PlayStation 5',
			'/\b(?:PlayStation\s+4|PS4)\b/i' => 'PlayStation 4',
			'/\b(?:PlayStation\s+3|PS3)\b/i' => 'PlayStation 3',
			'/\b(?:PlayStation\s+2|PS2)\b/i' => 'PlayStation 2',
			'/\b(?:PlayStation\s+Vita|PS\s*Vita|Vita)\b/i' => 'PS Vita',
			'/\b(?:PlayStation\s+Portable|PSP)\b/i' => 'PSP',
			'/\b(?:PlayStation|PS1|PSX)\b/i' => 'PlayStation',
			'/\b(?:Xbox\s+Series\s+[XS]|Xbox\s+Series|XSX)\b/i' => 'Xbox Series X|S',
			'/\b(?:Xbox\s+One|XBO)\b/i' => 'Xbox One',
			'/\b(?:Xbox\s+360|X360)\b/i' => 'Xbox 360',
			'/\b(?:Xbox)\b/i' => 'Xbox',
			'/\b(?:Sega\s+Dreamcast|Dreamcast)\b/i' => 'Dreamcast',
			'/\b(?:Sega\s+Saturn|Saturn)\b/i' => 'SEGA Saturn',
			'/\b(?:Sega\s+Genesis|Genesis|Mega\s+Drive)\b/i' => 'Genesis',
			'/\b(?:MS-?DOS)\b/i' => 'DOS',
			'/\b(?:PC|Windows)\b/i' => 'Windows',
		];
		foreach ($patterns as $pattern => $platform) {
			if (preg_match($pattern, $text)) {
				return $platform;
			}
		}
		return null;
	}

	/**
	 * Checks if an IGDB game matches a specific platform name.
	 */
	public static function gameMatchesPlatform(array $g, string $targetPlatform) : bool {
		$target = mb_strtolower(preg_replace('/[^a-z0-9]/', '', $targetPlatform));
		if (!$target) { return true; }
		foreach ($g['platforms'] ?? [] as $p) {
			$pname = mb_strtolower(preg_replace('/[^a-z0-9]/', '', $p['name'] ?? ''));
			if (!$pname) { continue; }
			if ($pname === $target || strpos($pname, $target) !== false || strpos($target, $pname) !== false) {
				return true;
			}
			// Explicit platform aliases
			if ($target === 'nes' && strpos($pname, 'entertainment') !== false) { return true; }
			if ($target === 'snes' && strpos($pname, 'supernintendo') !== false) { return true; }
			if (($target === 'genesis' || $target === 'megadrive') && (strpos($pname, 'genesis') !== false || strpos($pname, 'megadrive') !== false)) { return true; }
			if (($target === 'gamecube' || $target === 'ngc') && strpos($pname, 'gamecube') !== false) { return true; }
			if (($target === 'nintendoswitch' || $target === 'switch') && strpos($pname, 'switch') !== false) { return true; }
			if (($target === 'playstation5' || $target === 'ps5') && strpos($pname, '5') !== false && strpos($pname, 'playstation') !== false) { return true; }
			if (($target === 'playstation4' || $target === 'ps4') && strpos($pname, '4') !== false && strpos($pname, 'playstation') !== false) { return true; }
			if (($target === 'playstation3' || $target === 'ps3') && strpos($pname, '3') !== false && strpos($pname, 'playstation') !== false) { return true; }
			if (($target === 'playstation2' || $target === 'ps2') && strpos($pname, '2') !== false && strpos($pname, 'playstation') !== false) { return true; }
			if (($target === 'xboxseriesxs' || $target === 'xboxseries' || $target === 'xsx') && strpos($pname, 'series') !== false) { return true; }
			if ($target === 'wiiu' && strpos($pname, 'wiiu') !== false) { return true; }
		}
		return false;
	}

	/**
	 * Cleans retail product title (from UPCitemdb) for IGDB title search.
	 * Removes embedded barcodes, platform suffixes, and publisher noise.
	 */
	public static function cleanBarcodeTitle(string $raw, string $barcode = '') : string {
		$t = $raw;
		if ($barcode) {
			$t = str_replace($barcode, '', $t);
			if (strlen($barcode) === 14) {
				$t = str_replace(substr($barcode, -12), '', $t);
			}
		}
		$t = preg_replace('/\b[0-9]{8,14}\b/', '', $t);

		$noise = [
			'Nintendo Switch', 'Nintendo Wii U', 'Nintendo 3DS', 'Nintendo DS', 'Nintendo 64', 'Game Boy Advance',
			'PlayStation 5', 'PlayStation 4', 'PlayStation 3', 'PlayStation 2', 'PlayStation Vita',
			'Xbox Series X', 'Xbox Series S', 'Xbox One', 'Xbox 360',
			'Switch', 'Wii U', 'Wii', 'PS5', 'PS4', 'PS3', 'PS2', 'PSP', 'PS Vita', 'GBA', 'N64',
			'Standard Edition', 'Day One Edition', 'Collector\'s Edition', 'Limited Edition', 'Pre-Owned',
			'Electronic Arts', 'Take Two', 'Ubisoft', 'Bandai Namco', 'Square Enix', 'Capcom', 'Konami',
			'Action & Adventure Game', 'Video Game Software', 'All'
		];
		foreach ($noise as $n) {
			$t = preg_replace('/\b' . preg_quote($n, '/') . '\b/i', '', $t);
		}
		$t = trim(preg_replace('/[\-_:|]+/', ' ', $t));
		$t = trim(preg_replace('/\s+/', ' ', $t));
		return $t ?: $raw;
	}

	/**
	 * ISBN lookup via Open Library API.
	 * Returns book data array or null.
	 */
	public function searchByIsbn(string $isbn) : ?array {
		$clean = strtoupper(preg_replace('/[^0-9X]/i', '', $isbn));
		if (strlen($clean) !== 10 && strlen($clean) !== 13) { return null; }
		$url = "https://openlibrary.org/api/books?bibkeys=ISBN:" . rawurlencode($clean) . "&format=json&jscmd=data";
		$r = $this->http('GET', $url, ['User-Agent: MARLA-Intake/1.0']);
		$key = "ISBN:{$clean}";
		if (!$r || empty($r[$key])) { return null; }
		$b = $r[$key];
		$title = trim($b['title'] ?? '');
		$authors = array_values(array_filter(array_column($b['authors'] ?? [], 'name')));
		$pubs = array_values(array_filter(array_column($b['publishers'] ?? [], 'name')));
		$date = trim($b['publish_date'] ?? '');
		$cover = $b['cover']['large'] ?? ($b['cover']['medium'] ?? ($b['cover']['small'] ?? ''));
		return [
			'isbn' => $clean,
			'title' => $title,
			'authors' => $authors,
			'developers' => $authors,
			'publishers' => $pubs,
			'release_date' => $date,
			'year' => preg_match('/[0-9]{4}/', $date, $ym) ? $ym[0] : '',
			'summary' => is_string($b['notes'] ?? null) ? $b['notes'] : '',
			'cover_thumb' => $cover,
			'cover_full' => $cover,
			'url' => $b['url'] ?? "https://openlibrary.org/isbn/{$clean}",
			'is_isbn' => true,
			'platforms' => [],
			'game_type' => 0,
			'game_type_label' => 'Book',
			'same_work_ids' => [],
		];
	}
}
