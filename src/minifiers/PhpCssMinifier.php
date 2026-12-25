<?php

namespace compressor\minifiers;

/**
 * Minifying css using php script
 * 
 * @author Lajos Molnár <lajax.m@gmail.com>
 * @since 1.0
 */
class PhpCssMinifier extends \yii\base\BaseObject implements MinifierInterface
{

    /**
     * @var array Not used since 2.1, kept so that existing configs still work.
     * @deprecated
     */
    public $filters = [];

    /**
     * @var array Not used since 2.1, kept so that existing configs still work.
     * @deprecated
     */
    public $plugins = [];

    /**
     * @inheritdoc
     */
    public function minify($path)
    {
        return CssMinifier::minify(file_get_contents($path));
    }

}
