<?php

use yii\db\Migration;

/**
 * The knowledge base ("Tudástár", /tudastar): articles in categories, written by the moderators and admins in the
 * browser, every saved version kept in knowledge_revisions. See KnowledgeController.
 *
 * The articles are soft deleted like the posts (SoftDelete); a category can only be deleted while it is empty.
 */
class m261201_120000_create_knowledge_base extends Migration
{
    /**
     * {@inheritdoc}
     */
    public function safeUp()
    {
        $this->createTable('knowledge_categories', [
            'id' => $this->primaryKey(),
            'title' => $this->string(120)->notNull(),
            // the URL, /tudastar/<slug>; starts with a letter, so it can not be taken for an article (<id>-<slug>)
            'slug' => $this->string(120)->notNull()->unique(),
            'description' => $this->text(),
            // smaller first, then the title
            'sort' => $this->integer()->notNull()->defaultValue(0),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
            'updated_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
        ]);

        $this->createTable('knowledge_articles', [
            'id' => $this->primaryKey(),
            'category_id' => $this->integer()->notNull(),
            'title' => $this->string(160)->notNull(),
            // the title without accents, /tudastar/<id>-<slug>; a wrong one is redirected
            'slug' => $this->string(160)->notNull(),
            // one or two sentences for the lists, the search results and the meta description
            'summary' => $this->string(300),
            // sanitized HTML, see KnowledgeArticle::purify()
            'body' => $this->text()->notNull(),
            // smaller first in the category, then the title
            'sort' => $this->integer()->notNull()->defaultValue(0),
            'created_by' => $this->integer()->notNull(),
            'updated_by' => $this->integer()->notNull(),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
            'updated_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
            'deleted_at' => $this->timestamp(),
            'deleted_by' => $this->integer(),
        ]);

        $this->addForeignKey('fk_knowledge_articles_category_id', 'knowledge_articles', 'category_id', 'knowledge_categories', 'id', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_knowledge_articles_created_by', 'knowledge_articles', 'created_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_knowledge_articles_updated_by', 'knowledge_articles', 'updated_by', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_knowledge_articles_deleted_by', 'knowledge_articles', 'deleted_by', 'users', 'id', 'SET NULL', 'CASCADE');
        $this->createIndex('idx_knowledge_articles_category_id_sort', 'knowledge_articles', ['category_id', 'sort']);

        // every saved version, the current one too
        $this->createTable('knowledge_revisions', [
            'id' => $this->primaryKey(),
            'article_id' => $this->integer()->notNull(),
            'user_id' => $this->integer()->notNull(),
            'category_id' => $this->integer()->notNull(),
            'title' => $this->string(160)->notNull(),
            'summary' => $this->string(300),
            'body' => $this->text()->notNull(),
            // the revision this one brought back, see KnowledgeController::actionRestore()
            'restored_from_id' => $this->integer(),
            'created_at' => $this->timestamp()->notNull()->defaultExpression('now()'),
        ]);

        $this->addForeignKey('fk_knowledge_revisions_article_id', 'knowledge_revisions', 'article_id', 'knowledge_articles', 'id', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_knowledge_revisions_user_id', 'knowledge_revisions', 'user_id', 'users', 'id', 'RESTRICT', 'CASCADE');
        $this->addForeignKey('fk_knowledge_revisions_restored_from_id', 'knowledge_revisions', 'restored_from_id', 'knowledge_revisions', 'id', 'SET NULL', 'CASCADE');
        $this->createIndex('idx_knowledge_revisions_article_id', 'knowledge_revisions', ['article_id', 'id']);

        $this->addColumn('activities', 'knowledge_article_id', $this->integer());
        $this->createIndex('idx_activities_knowledge_article_id', 'activities', 'knowledge_article_id');
    }

    /**
     * {@inheritdoc}
     */
    public function safeDown()
    {
        $this->dropColumn('activities', 'knowledge_article_id');
        $this->dropTable('knowledge_revisions');
        $this->dropTable('knowledge_articles');
        $this->dropTable('knowledge_categories');
    }
}
