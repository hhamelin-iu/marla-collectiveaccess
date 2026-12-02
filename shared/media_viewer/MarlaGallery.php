<?php
/**
 * MARLA Lightweight Image Gallery Viewer (zero external dependencies)
 * Shared by both CollectiveAccess Providence and Pawtucket.
 */
require_once(__CA_LIB_DIR__.'/Configuration.php');
require_once(__CA_LIB_DIR__.'/Media/IMediaViewer.php');
require_once(__CA_LIB_DIR__.'/Media/BaseMediaViewer.php');

class MarlaGallery extends BaseMediaViewer implements IMediaViewer {
	protected static $s_callbacks = [];

	private static $web_safe_mimes = [
		'image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'
	];

	private static function cleanLabel($raw) : string {
		$s = trim((string)$raw);
		if ($s === '' || preg_match('/^\[?BLANK\]?$/i', $s)) {
			return '';
		}
		return $s;
	}

	private static function pickDisplayUrl(array $urls, ?string $orig_mime) : string {
		$mime = strtolower((string)$orig_mime);
		if (in_array($mime, self::$web_safe_mimes, true) && !empty($urls['original'])) {
			return (string)$urls['original'];
		}
		foreach (['large', 'mediumlarge', 'original'] as $ver) {
			if (!empty($urls[$ver])) {
				return (string)$urls[$ver];
			}
		}
		return '';
	}

	public static function getViewerHTML($po_request, $ps_identifier, $pa_data=null, $pa_options=null) {
		$o_view = BaseMediaViewer::getView($po_request);
		if (!$o_view) {
			return _t('Could not load viewer');
		}

		$t_instance = $pa_data['t_instance'] ?? null;
		$t_subject  = $pa_data['t_subject'] ?? null;
		$t_media    = $pa_data['t_media'] ?? $t_subject;

		$check_access = caGetOption('checkAccess', $pa_options, null);
		if ($check_access === null && defined('__CA_APP_TYPE__') && __CA_APP_TYPE__ === 'PAWTUCKET') {
			$check_access = caGetUserAccessValues($po_request);
		}

		$slides = [];
		$initial_index = 0;
		$active_rep_id = ($t_instance && is_a($t_instance, 'ca_object_representations')) ? (int)$t_instance->getPrimaryKey() : 0;

		if ($t_instance && is_a($t_instance, 'ca_object_representations') && $t_media && !is_a($t_media, 'ca_object_representations') && method_exists($t_media, 'getRepresentations')) {
			$rep_opts = [];
			if (is_array($check_access) && sizeof($check_access) > 0) {
				$rep_opts['checkAccess'] = $check_access;
			}
			$reps = $t_media->getRepresentations(['small', 'large', 'original'], null, $rep_opts);
			if (is_array($reps) && sizeof($reps) > 0) {
				$rep_ids = array_values(array_filter(array_map(function($r) { return (int)($r['representation_id'] ?? 0); }, $reps)));
				$t_rep = new ca_object_representations();
				$labels = $rep_ids ? $t_rep->getPreferredDisplayLabelsForIDs($rep_ids) : [];

				foreach ($reps as $rep) {
					$rid = (int)($rep['representation_id'] ?? 0);
					$mime = (string)($rep['mimetype'] ?? ($rep['info']['original']['MIMETYPE'] ?? ($rep['info']['INPUT']['MIMETYPE'] ?? '')));
					if ($mime !== '' && stripos($mime, 'image/') !== 0) {
						continue;
					}
					$urls = is_array($rep['urls'] ?? null) ? $rep['urls'] : [];
					$src = self::pickDisplayUrl($urls, $mime);
					if ($src === '') { continue; }
					$thumb = (string)($urls['small'] ?? $urls['large'] ?? $src);
					$dl = (string)($urls['original'] ?? $src);
					$w = (int)($rep['info']['original']['WIDTH'] ?? ($rep['info']['large']['WIDTH'] ?? 0));
					$h = (int)($rep['info']['original']['HEIGHT'] ?? ($rep['info']['large']['HEIGHT'] ?? 0));
					$orig_fn = (string)($rep['info']['ORIGINAL_FILENAME'] ?? '');

					if ($rid === $active_rep_id) {
						$initial_index = count($slides);
					}
					$slides[] = [
						'id' => $rid,
						'src' => $src,
						'thumb' => $thumb,
						'download' => $dl,
						'filename' => $orig_fn !== '' ? $orig_fn : basename(parse_url($dl, PHP_URL_PATH) ?: 'image.jpg'),
						'label' => self::cleanLabel($labels[$rid] ?? ''),
						'width' => $w,
						'height' => $h,
					];
				}
			}
		}

		// Fallback: single representation, site page media, or FT_MEDIA attribute
		if (count($slides) === 0 && $t_instance) {
			$is_attr = is_a($t_instance, 'ca_attribute_values');
			if ($is_attr) {
				$t_instance->useBlobAsMediaField(true);
				$fld = 'value_blob';
			} else {
				$fld = 'media';
			}
			$mime = (string)$t_instance->getMediaInfo($fld, 'original', 'MIMETYPE');
			if ($mime === '') {
				$mime = (string)$t_instance->getMediaInfo($fld, 'INPUT', 'MIMETYPE');
			}
			$urls = [
				'original' => $t_instance->hasMediaVersion($fld, 'original') ? $t_instance->getMediaUrl($fld, 'original') : '',
				'large' => $t_instance->hasMediaVersion($fld, 'large') ? $t_instance->getMediaUrl($fld, 'large') : '',
				'mediumlarge' => $t_instance->hasMediaVersion($fld, 'mediumlarge') ? $t_instance->getMediaUrl($fld, 'mediumlarge') : '',
				'small' => $t_instance->hasMediaVersion($fld, 'small') ? $t_instance->getMediaUrl($fld, 'small') : '',
			];
			$src = self::pickDisplayUrl($urls, $mime);
			if ($src !== '') {
				$dl = $urls['original'] ?: $src;
				$orig_fn = (string)$t_instance->getMediaInfo($fld, 'ORIGINAL_FILENAME');
				$slides[] = [
					'id' => (int)$t_instance->getPrimaryKey(),
					'src' => $src,
					'thumb' => $urls['small'] ?: ($urls['large'] ?: $src),
					'download' => $dl,
					'filename' => $orig_fn !== '' ? $orig_fn : basename(parse_url($dl, PHP_URL_PATH) ?: 'image.jpg'),
					'label' => method_exists($t_instance, 'get') ? self::cleanLabel($t_instance->get('preferred_labels')) : '',
					'width' => (int)$t_instance->getMediaInfo($fld, 'original', 'WIDTH'),
					'height' => (int)$t_instance->getMediaInfo($fld, 'original', 'HEIGHT'),
				];
			}
		}

		$title = '';
		$idno = '';
		if ($t_subject && method_exists($t_subject, 'get')) {
			$title = self::cleanLabel($t_subject->get($t_subject->tableName().'.preferred_labels'));
			$id_fld = $t_subject->getProperty('ID_NUMBERING_ID_FIELD');
			if ($id_fld) {
				$idno = trim((string)$t_subject->get($t_subject->tableName().'.'.$id_fld));
			}
		}

		$allow_download = true;
		if (defined('__CA_APP_TYPE__') && __CA_APP_TYPE__ === 'PROVIDENCE') {
			$allow_download = $po_request->user && ($po_request->user->canDoAction('can_download_media') || $po_request->user->canDoAction('can_download_ca_object_representations'));
		}

		$o_view->setVar('marla_gallery_data', [
			'title' => $title,
			'idno' => $idno,
			'initialIndex' => $initial_index,
			'allowDownload' => (bool)$allow_download,
			'slides' => $slides,
		]);

		return $o_view->render('MarlaGallery.php');
	}

	public static function getViewerData($po_request, $ps_identifier, $pa_data=null, $pa_options=null) {
		return _t('No data');
	}
}
