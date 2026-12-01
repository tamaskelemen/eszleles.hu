<?php
/**
 * @link http://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license http://www.yiiframework.com/license/
 */

namespace app\assets;

use yii\web\AssetBundle;

/**
 * Main application asset bundle.
 *
 * @author Qiang Xue <qiang.xue@gmail.com>
 * @since 2.0
 */
class AppAsset extends AssetBundle
{
    public $basePath = '@webroot';
    public $baseUrl = '@web';
    public $css;
    public $js;
    public $depends = [
        'yii\web\YiiAsset',
        'app\assets\BootstrapAsset'
    ];

    public function __construct($config = [])
    {
        $this->css = [
            "css/site.css?v=" .filemtime("../web/css/site.css"),
        ];

        $this->js = [
            'js/common.js?v=' . filemtime('../web/js/common.js'),
            'js/night-mode.js?v=' . filemtime('../web/js/night-mode.js'),
            'js/likes.js?v=' . filemtime('../web/js/likes.js'),
            'js/cookie-consent.js?v=' . filemtime('../web/js/cookie-consent.js'),
        ];

        parent::__construct($config);
    }
}
