<?php

namespace compressor\tests;

use compressor\Component;
use compressor\minifiers\MinifierInterface;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\helpers\FileHelper;
use yii\web\AssetBundle;
use yii\web\View;

class BrokenMinifier implements MinifierInterface
{

    public function minify($path)
    {
        throw new \RuntimeException('broken');
    }

}

class MinifierTest extends TestCase
{

    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/' . uniqid('compressor');
        FileHelper::createDirectory($this->dir . '/web/assets');
        FileHelper::createDirectory($this->dir . '/source');
        $_SERVER['SCRIPT_FILENAME'] = $this->dir . '/web/index.php';
        $_SERVER['SCRIPT_NAME'] = $_SERVER['REQUEST_URI'] = '/index.php';

        new \yii\web\Application([
            'id' => 'test',
            'basePath' => $this->dir,
            'components' => [
                'errorHandler' => ['class' => 'yii\web\ErrorHandler', 'silentExitOnException' => true],
                'assetManager' => ['basePath' => $this->dir . '/web/assets', 'baseUrl' => '/assets'],
            ],
        ]);
        Yii::$app->errorHandler->unregister();
    }

    protected function tearDown(): void
    {
        Yii::$app = null;
        FileHelper::removeDirectory($this->dir);
    }

    private function render(array $files, array $config)
    {
        $bundle = ['class' => AssetBundle::class, 'sourcePath' => $this->dir . '/source'];
        foreach ($files as $name => $content) {
            file_put_contents($this->dir . '/source/' . $name, $content);
            $bundle[pathinfo($name, PATHINFO_EXTENSION)][] = $name;
        }

        $view = new View();
        Yii::$app->set('view', $view);
        Yii::$app->assetManager->bundles = ['test' => $bundle];
        new Component($config);

        ob_start();
        $view->beginPage();
        $view->head();
        $view->beginBody();
        $view->registerAssetBundle('test');
        $view->endBody();
        $view->endPage();

        return ob_get_clean();
    }

    /**
     * @return string content of the only published file that matches the pattern
     */
    private function published($pattern)
    {
        $files = glob($this->dir . '/web/assets/*/' . $pattern);
        $this->assertCount(1, $files);

        return file_get_contents($files[0]);
    }

    public function testMinify()
    {
        $html = $this->render(['a.css' => '.a { top: 0; }', 'a.js' => "var a = 1;\n\nvar b = 2;\n"], ['combine' => false]);

        $this->assertStringContainsString('/a.min.css', $html);
        $this->assertStringContainsString('/a.min.js', $html);
        $this->assertSame('.a{top:0}', $this->published('a.min.css'));
        $this->assertSame('var a=1;var b=2;', $this->published('a.min.js'));
    }

    public function testModernJs()
    {
        $this->render(['a.js' => "let a = `x`\nlet b = c => /\"[/]'/.test(c)\nlet d = `1  \${f(`2  3`)}`\n"], ['combine' => false]);
        $this->assertSame("let a=`x`\nlet b=c=>/\"[/]'/.test(c)\nlet d=`1  \${f(`2  3`)}`", $this->published('a.min.js'));
    }

    public function testOriginalIsServedWhenMinifierFails()
    {
        $css = '.a { top: 0 } /* not closed';
        $this->render(['a.css' => $css, 'a.js' => 'var a = 1;'], ['combine' => false, 'minifier' => ['js' => BrokenMinifier::class]]);

        $this->assertSame($css, $this->published('a.min.css'));
        $this->assertSame('var a = 1;', $this->published('a.min.js'));
    }

    public function testGz()
    {
        $this->render(['a.css' => '.a { top: 0; }', 'b.min.css' => '.b{top:0}'], ['combine' => false, 'createGz' => true]);

        $this->assertSame('.a{top:0}', gzdecode($this->published('a.min.css.gz')));
        $this->assertSame('.b{top:0}', gzdecode($this->published('b.min.css.gz')));
    }

    public function testNoTemporaryFilesAreLeft()
    {
        $this->render(['a.css' => '.a { top: 0; }'], ['createGz' => true]);
        $this->assertSame([], FileHelper::findFiles($this->dir . '/web', ['only' => ['*.tmp']]));
    }

    public function testCombinedJsFilesAreSeparated()
    {
        $this->render(['a.js' => '(function () { a() })()', 'b.js' => '(function () { b() })()'], ['combine' => true]);
        $this->assertMatchesRegularExpression('~\)\(\)\s*;~', $this->published('*.com.js'));
    }

    public function testOldOptionsAreAccepted()
    {
        $this->render(['a.css' => '.a { top: 0; }', 'a.js' => 'var a = 1;'], ['combine' => false, 'minifier' => [
            'js' => ['class' => 'compressor\minifiers\PhpJsMinifier', 'options' => ['flaggedComments' => true]],
            'css' => ['class' => 'compressor\minifiers\PhpCssMinifier', 'filters' => ['RemoveComments' => true], 'plugins' => []],
        ]]);
        $this->assertSame('.a{top:0}', $this->published('a.min.css'));
    }

}
