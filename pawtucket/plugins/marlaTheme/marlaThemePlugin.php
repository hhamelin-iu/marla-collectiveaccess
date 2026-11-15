<?php
/**
 * MARLA Pawtucket integration plugin.
 *
 * Loads MARLA view helpers cleanly on every request (including AJAX Browse
 * pagination and Detail fragments) without mutating core app/helpers/themeHelpers.php.
 */
class marlaThemePlugin extends BaseApplicationPlugin {
    protected $opo_config;

    public function __construct($ps_plugin_path) {
        $this->description = _t('MARLA Pawtucket helper loader and theme support');
        $confPath = __DIR__ . '/conf/marlaTheme.conf';
        $this->opo_config = file_exists($confPath) ? Configuration::load($confPath) : null;
        parent::__construct();

        $helperCandidates = [
            __CA_THEME_DIR__ . '/helpers/marlaHelpers.php',
            __CA_THEMES_DIR__ . '/marla/helpers/marlaHelpers.php',
        ];
        foreach ($helperCandidates as $helperPath) {
            if (is_file($helperPath)) {
                require_once($helperPath);
                break;
            }
        }
    }

    public function checkStatus() {
        return [
            'description' => $this->getDescription(),
            'errors' => [],
            'warnings' => [],
            'available' => $this->opo_config ? ((bool)$this->opo_config->get('enabled')) : true,
        ];
    }

    public static function getRoleActionList() {
        return [];
    }
}
