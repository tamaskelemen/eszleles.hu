<?php

use app\components\news\PostNews;
use app\models\Post;
use yii\db\Migration;

/**
 * Moves the four hand-written articles of the home page ("Hírek") into public announcements of the admin. Nobody is
 * notified. Their old anchors (/#egterkep) are kept in `anchor`, the home page redirects them to the posts.
 */
class m261128_170000_move_home_news_into_posts extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $adminId = (new \yii\db\Query())->select('id')->from('users')->where(['is_admin' => true])->orderBy('id')->scalar();
        if ($adminId === false) {
            throw new \RuntimeException('Nincs admin felhasználó, akihez a közlemények tartozhatnának.');
        }

        foreach (self::articles() as $article) {
            $this->insert('posts', [
                'user_id' => $adminId,
                'kind' => Post::KIND_ANNOUNCEMENT,
                'is_public' => true,
                'title' => $article['title'],
                'slug' => Post::makeSlug($article['title']),
                'body' => Post::purify($article['body']),
                'image_path' => $article['image'][0] ?? null,
                'image_width' => $article['image'][1] ?? null,
                'image_height' => $article['image'][2] ?? null,
                'anchor' => $article['anchor'],
                'created_at' => $article['date'],
                'updated_at' => $article['date'],
            ]);

            PostNews::sync(Post::find()->andWhere(['anchor' => $article['anchor']])->one());
        }
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $ids = (new \yii\db\Query())->select('id')->from('posts')->where(['anchor' => array_column(self::articles(), 'anchor')])->column();
        $this->delete('news_items', ['subject_type' => PostNews::SUBJECT, 'subject_id' => $ids]);
        $this->delete('posts', ['id' => $ids]);
    }

    /**
     * @return array[] the articles as they were on the home page, oldest first
     */
    private static function articles()
    {
        return [
            [
                'anchor' => 'elindult-az-eszlelesfeltolto',
                'title' => 'Elindult az észlelésfeltöltő!',
                'date' => '2021-05-19 12:00:00',
                'body' => <<<'HTML'
<p>A <a href="http://vcse.hu">Vega Csillagászati Egyesület</a> elindította a saját észlelésfeltöltőjét, nem csak a
tagjainak. Bárki ingyenesen regisztrálhat, és feltöltheti akár képes, akár szöveges észleléseit, asztrofotóit. Célunk,
hogy hosszútávra és szervezetten, kereshető formában megőrizzük a magyar amatőrcsillagász társadalom hosszú évek alatt
gyűjtött megfigyeléseit.</p>
<p>Folyamatosan fejlesztjük az oldalt.<br>Az oldalon szabadidőnkben, bármilyen profit nélkül dolgozunk, de a terveink
listája hosszú. Ahogy időnk engedi, egyre több funkcióval szeretnénk ellátni oldalunk (amatőr)csillagász társaink
örömére</p>
HTML,
            ],
            [
                'anchor' => 'vega-eszlelesek-feltoltve',
                'title' => 'VEGA észlelések feltöltve',
                'date' => '2021-05-20 12:00:00',
                'body' => <<<'HTML'
<p>A <a href="http://vcse.hu/vega-lista/">VEGA</a> a Vega Csillagászati egyesület folyóirata, amelyben évtizedek óta
publikálva vannak az amatőrcsillagászati megfigyelések. Ezeket összegyűjtve, rendezett formában elérhetővé tettük
weboldalunkon.</p>
<p>A VEGA-ban közel 30 évre visszamenőleg találhatunk amatőrcsillagász megfigyeléseket. Most végre lehetőség nyílik
hosszú idő távlatából újraolvasni egy-egy adott csillaghalmaz, üstökös, vagy épp nóva megfigyelést. Érdekes lehet
felfedezni, az idő folyamán milyen változások látszanak - akár a természet változása, akár a távcsövek, eszközök
fejlődése miatt.</p>
HTML,
            ],
            [
                'anchor' => 'megujulas',
                'title' => 'Megújulás',
                'date' => '2026-11-24 12:00:00',
                'body' => <<<'HTML'
<p>Sok idő eltelt, mióta rendes törődést kapott ez az oldal. Stabilan növekszik az észlelők száma, ezzel arányosan,
mind mennyiségben, mind minőségben gyarapodik az észlelések gyűjteménye.</p>
<p>Megérett az idő, hogy az elavult rendszerünk megújuljon! Új külső, új tartalom. Lássuk, mi is változott!</p>
<ul>
<li>Új design, ami egy picit közelebb került így a trendekhez,</li>
<li>Éjszakai mód. Most már sokkal szemkímélőbb lesz az éjszakai, távcső melletti használat,</li>
<li>Értesítések: ha új hozzászólás érkezik egy kép alá (akár válaszként), értesítjük róla azt, akit ilyenkor értesíteni
kell,</li>
<li>„Korábbi eszközök” funkció feltöltésnél: Ha ugyanazt a felszerelést használtad, mint egy korábbi észlelésednél, már
nem kell újra kitöltened az összes mezőt.</li>
<li>Képek módosítása: egy újabb, másféle képkidolgozás, vagy komplett csere. Az észlelés módosításánál új képet lehet
feltölteni, lecserélve az előzőt. A korábbi verziók elérhetőek, így akár évekkel később visszatérve, kidolgozva
ugyanazt a nyers képet meg tudjuk mutatni a képeink evolúcióját,</li>
<li>Pár technikai apróság, amiről jobb nem is beszélni.</li>
</ul>
<p>További fejlesztések várhatóak, amint idő engedi. Noha igyekszünk lépést tartani a technológiával, néhány,
motorháztető alatti apróság a rendíthetetlen AI ellenére is marad, ugyanis az oldal fejlesztőjének ez egy
nosztalgiaprojektje is egyben.</p>
HTML,
            ],
            [
                'anchor' => 'egterkep',
                'title' => 'Égtérkép',
                'date' => '2026-11-25 12:00:00',
                'image' => ['/pictures/egterkep.jpg', 1280, 815],
                'body' => <<<'HTML'
<p>Az égboltra raktuk az észleléseket! <a href="/egterkep">Nézd meg te is</a>, hogy a közösségünk mekkora részét fedte
le megfigyeléseivel az égboltnak. Egy kis statisztika, mely idővel csak bővülni, szépülni fog.</p>
<p>Természetesen, ha valakit a saját statisztikája érdekel, úgy a saját profilján megteheti. Jó kihívás minden
csillagképben csak egy valamit megfigyelni...</p>
HTML,
            ],
        ];
    }
}
