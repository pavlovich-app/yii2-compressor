<?php

namespace compressor\minifiers;

/**
 * Minifying js using php script.
 * 
 * @author Lajos Molnár <lajax.m@gmail.com>
 * @since 1.0
 */
class PhpJsMinifier extends \yii\base\BaseObject implements MinifierInterface
{

    /**
     * @var array Not used since 2.1, kept so that existing configs still work.
     * License comments are always preserved.
     * @deprecated
     */
    public $options = [];

    /**
     * @inheritdoc
     */
    public function minify($path)
    {
        return JsMinifier::minify(file_get_contents($path));
    }

}
