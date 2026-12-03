<?php

declare(strict_types=1);

/**
 * @package   Genesis
 * @author    Dazzle Software https://dazzlesoftware.org
 * @copyright Copyright (C) 2026 Dazzle Software, LLC
 * @license   GNU/GPLv3 and later
 */

namespace Genesis\Admin\Controller\Html;

use Genesis\Component\Admin\HtmlController;
use Genesis\Framework\ThemeInstaller;

/**
 * Class Install
 * @package Genesis\Admin\Controller\Html
 */
class Install extends HtmlController
{
    /**
     * @return string
     */
    public function index(): string
    {
        if (!$this->authorize('updates.manage') || !\class_exists('\Genesis\Framework\ThemeInstaller')) {
            $this->forbidden();
        }

        $installer = new ThemeInstaller();
        $installer->initialized = true;
        $installer->loadExtension($this->container['theme.name']);
        $installer->installDefaults();
        $installer->installSampleData();
        $installer->finalize();

        $this->params['actions'] = $installer->actions;

        return $this->render('@genesis-admin/pages/install/install.html.twig', $this->params);
    }
}
