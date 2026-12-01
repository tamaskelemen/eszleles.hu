<?php
namespace app\commands;

use app\components\Helper;
use app\models\Observe;
use app\models\KnowledgeArticle;
use app\models\KnowledgeCategory;
use app\models\Post;
use \XMLWriter;
use yii\console\Controller;
class SitemapController extends Controller
{
    public $file = __DIR__ . '/../web/sitemap.xml';
    public function actionIndex()
    {

        $this->createFile();
        $xml = new XMLWriter();
        $xml->openURI($this->file);

        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->endAttribute();

        foreach (Observe::getAllTypes() as $type) {
            $xml->startElement('url');

            $xml->startElement('loc');
            $category = lcfirst(Helper::replaceUnaccent($type));
            $url = \Yii::$app->params['homeUrl'] . "/" . $category . "/";
            $xml->text($url);
            $xml->endElement(); //loc

            $xml->startElement('changefreq');
            $xml->text('daily');
            $xml->endElement();

            $xml->startElement('priority');
            $xml->text('1.0');
            $xml->endElement();

            $xml->endElement(); // url
        }

        foreach ($this->getObservations() as $observation) {
            $xml->startElement('url');

            $xml->startElement('loc');
            $category = lcfirst(Helper::replaceUnaccent(Observe::getTypeName($observation->type)));
            $url = \Yii::$app->params['homeUrl'] . "/" . $category. "/" . $observation->id;
            $xml->text($url);
            $xml->endElement();

            $xml->endElement();
        }

        // the public posts (blogs and announcements)
        foreach (Post::find()->isPublic()->select(['id', 'slug', 'updated_at'])->each(500) as $post) {
            $xml->startElement('url');

            $xml->startElement('loc');
            $xml->text(\Yii::$app->params['homeUrl'] . '/bejegyzes/' . $post->id . '-' . $post->slug);
            $xml->endElement();

            $xml->startElement('lastmod');
            $xml->text(date('Y-m-d', strtotime($post->updated_at)));
            $xml->endElement();

            $xml->endElement();
        }

        // the knowledge base
        $urls = [\Yii::$app->params['homeUrl'] . '/tudastar' => null];
        foreach (KnowledgeCategory::find()->select(['slug', 'updated_at'])->each(500) as $category) {
            $urls[\Yii::$app->params['homeUrl'] . '/tudastar/' . $category->slug] = $category->updated_at;
        }
        foreach (KnowledgeArticle::find()->select(['id', 'slug', 'updated_at'])->each(500) as $article) {
            $urls[\Yii::$app->params['homeUrl'] . '/tudastar/' . $article->id . '-' . $article->slug] = $article->updated_at;
        }

        foreach ($urls as $url => $updatedAt) {
            $xml->startElement('url');
            $xml->startElement('loc');
            $xml->text($url);
            $xml->endElement();
            if ($updatedAt !== null) {
                $xml->startElement('lastmod');
                $xml->text(date('Y-m-d', strtotime($updatedAt)));
                $xml->endElement();
            }
            $xml->endElement();
        }

        $xml->endElement(); //urlset

        $xml->flush();
    }

    private function createFile()
    {
        if (!is_file($this->file)) {
            file_put_contents($this->file,'');
        }
    }

    public function getObservations() {
        $observations = Observe::find()->all();
        return $observations;
    }
}