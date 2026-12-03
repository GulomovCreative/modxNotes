<?php

require_once dirname(__DIR__) . '/model/modxnotes.class.php';

/**
 * The home manager controller for modxNotes.
 *
 */
class modxNotesHomeManagerController extends modExtraManagerController
{
    /** @var modxNotes $modxNotes */
    public $modxNotes;


    /**
     *
     */
    public function initialize()
    {
        $this->modxNotes = new modxNotes($this->modx);
        parent::initialize();
    }


    /**
     * @return array
     */
    public function getLanguageTopics()
    {
        return ['modxnotes:default'];
    }


    /**
     * @return bool
     */
    public function checkPermissions()
    {
        return $this->modx->hasPermission('modxnotes_view');
    }


    /**
     * @return null|string
     */
    public function getPageTitle()
    {
        return $this->modx->lexicon('modxnotes');
    }


    /**
     * The page is a Svelte app from src/, built into assets/components/modxnotes/mgr/
     *
     * @return void
     */
    public function loadCustomCssJs()
    {
        // For modxNotesItem: xPDO 2 has no autoloader for the classes of a package
        $this->modx->loadClass('modxNotesItem');
        $config = [
            'connectorUrl' => $this->modxNotes->config['connectorUrl'],
            'auth' => $this->modx->user->getUserToken($this->modx->context->get('key')),
            // The page hides what the user may not do, the processors check it anyway
            'permissions' => [
                'save' => $this->modx->hasPermission('modxnotes_save'),
                'remove' => $this->modx->hasPermission('modxnotes_remove'),
            ],
            'colors' => modxNotesItem::COLORS,
            'language' => $this->modx->getOption('manager_language', null, $this->modx->getOption('cultureKey')),
            'managerUrl' => $this->modx->getOption('manager_url', null, MODX_MANAGER_URL),
            'username' => $this->modx->user->get('username'),
            'now' => modxNotesItem::now($this->modx),
        ];
        // JSON_INVALID_UTF8_SUBSTITUTE: a broken byte in a username must not turn the config into an empty script
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE;
        $this->addHtml('<script>window.modxNotesConfig = ' . json_encode($config, $flags) . ';</script>');

        $dev = $this->getDevServerUrl();
        if ($dev !== '') {
            $this->addHtml('<script type="module" src="' . htmlspecialchars($dev . '@vite/client') . '"></script>');
            $this->addHtml('<script type="module" src="' . htmlspecialchars($dev . 'src/main.ts') . '"></script>');

            return;
        }
        // The files keep their names from version to version: the version makes the browser take the new ones
        $url = $this->modxNotes->config['assetsUrl'] . 'mgr/';
        $version = '?v=' . modxNotes::VERSION;
        $this->addCss($url . 'main.css' . $version);
        $this->addHtml('<script type="module" src="' . $url . 'main.js' . $version . '"></script>');
    }


    /**
     * Vite dev server of the stand (docker/README.md), or '' for the built page.
     * Only the environment turns it on: a site has no MODXNOTES_DEV_URL and always loads the bundle
     *
     * @return string
     */
    protected function getDevServerUrl()
    {
        $url = trim((string)getenv('MODXNOTES_DEV_URL'));

        return $url === '' ? '' : rtrim($url, '/') . '/';
    }


    /**
     * @return string
     */
    public function getTemplateFile()
    {
        $this->content .= '<div id="modxnotes-app"></div>';

        return '';
    }
}