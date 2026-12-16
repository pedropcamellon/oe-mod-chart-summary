<?php

/**
 * OpenEMR Patient Chart Summary dashboard
 *
 * @package   OpenEMR
 * @link      http://www.open-emr.org
 * @author    Pedro P. Camellon <pedropcamellon@gmail.com>
 * @copyright Copyright (c) 2026 Pedro P. Camellon
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\ChartSummary\Controllers;

use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Twig\TwigContainer;
use OpenEMR\Core\Kernel;
use OpenEMR\Modules\ChartSummary\Routes;

class HomeController
{
    private object $twig;

    public function __construct()
    {
        $twigContainer = new TwigContainer(dirname(__DIR__, 2) . '/templates', new Kernel());
        $this->twig = $twigContainer->getTwig();
    }

    public function render(): void
    {
        $data = [
            'csrf_token' => CsrfUtils::collectCsrfToken(),
            'webroot' => $GLOBALS['webroot'],
            'module_name' => 'Patient Chart Summary',
            'module_version' => '1.0.0',
            'configUrl' => Routes::getConfigUrl(),
            'formsConfigUrl' => Routes::getActionUrl('forms-config'),
        ];

        echo $this->twig->render('home.html.twig', $data);
    }
}
