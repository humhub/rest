<?php

namespace rest\api;

use Codeception\Util\HttpCode;
use humhub\modules\content\services\ContentTagService;
use humhub\modules\post\models\Post;
use humhub\modules\rest\definitions\PostDefinitions;
use humhub\modules\topic\models\Topic;
use PHPUnit\Framework\Assert;
use rest\ApiTester;
use tests\codeception\_support\HumHubApiTestCest;
use yii\helpers\ArrayHelper;

class PostCest extends HumHubApiTestCest
{
    protected $recordModelClass = Post::class;
    protected $recordDefinitionFunction = [PostDefinitions::class, 'getPost'];

    public function testList(ApiTester $I)
    {
        $I->wantTo('see all posts');
        $I->amAdmin();

        $I->seePaginationGetResponse('post', $this->getRecordDefinitions([1,2,4,6,7,8,9,10,12,13,14]));
    }

    public function testFindByContainer(ApiTester $I)
    {
        $I->wantTo('find posts by container');
        $I->amAdmin();

        $I->seePaginationGetResponse('post/container/1', $this->getRecordDefinitions([1,2]));
        $I->seePaginationGetResponse('post/container/4', $this->getRecordDefinitions([7,8,9]));
    }

    public function testView(ApiTester $I)
    {
        $I->wantTo('see a post by id');
        $I->amAdmin();

        $I->sendGet('post/1');
        $I->seeSuccessResponseContainsJson($this->getRecordDefinition(1));

        $I->sendGet('post/3');
        $I->seeForbiddenMessage('You cannot view this content!');

        $I->sendGet('post/123');
        $I->seeNotFoundMessage('Requested content not found!');
    }

    public function testCreate(ApiTester $I)
    {
        $I->wantTo('create a post');
        $I->amAdmin();

        $I->sendPost('post/container/1', [
            'data' => [
                'message' => 'New created message from API test',
            ],
        ]);
        $I->seeSuccessResponseContainsJson($this->getRecordDefinition(15));
    }

    public function testCreateScheduled(ApiTester $I)
    {
        $I->wantTo('create a scheduled post');
        $I->amAdmin();

        $scheduledDate = (new \Datetime('tomorrow'))->format('Y-m-d H:i:s');

        $I->sendPost('post/container/1', [
            'data' => [
                'message' => 'New created message from API test',
                'content' => [
                    'metadata' => [
                        'scheduled_at' => $scheduledDate,
                    ],
                ],
            ],
        ]);

        $I->seeSuccessResponseContainsJson(ArrayHelper::merge($this->getRecordDefinition(16), [
            'content' => [
                'metadata' => [
                    'scheduled_at' => $scheduledDate,
                ],
            ],
        ]));
    }

    public function testCreateWithTopics(ApiTester $I)
    {
        $I->wantTo('create a post with topics');
        $I->amAdmin();
        $I->haveHttpHeader('Content-Type', 'application/json');

        $this->createGlobalTopic('Global test topic');

        $I->sendPost('post/container/4', [
            'data' => [
                'message' => 'New post with topics from API test',
                'content' => [
                    'topics' => [
                        ['name' => 'Test topic from container 4'],
                        ['name' => 'Global test topic'],
                        ['name' => 'New topic from API test'],
                    ],
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->seeTopicNames($I, ['Test topic from container 4', 'Global test topic', 'New topic from API test']);

        $newTopic = Topic::findOne(['name' => 'New topic from API test']);
        Assert::assertNotNull($newTopic);
        Assert::assertSame(4, (int)$newTopic->contentcontainer_id);
    }

    public function testUpdateWithTopics(ApiTester $I)
    {
        $I->wantTo('update the topics of a post');
        $I->amAdmin();
        $I->haveHttpHeader('Content-Type', 'application/json');

        $this->createGlobalTopic('Global test topic');

        $I->sendPut('post/7', [
            'data' => [
                'content' => [
                    'topics' => [
                        ['name' => 'Test topic from container 4'],
                        ['name' => 'Global test topic'],
                    ],
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->seeTopicNames($I, ['Test topic from container 4', 'Global test topic']);

        $I->sendPut('post/7', [
            'data' => [
                'content' => [
                    'topics' => [
                        ['name' => 'Global test topic'],
                    ],
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->seeTopicNames($I, ['Global test topic']);

        $I->sendPut('post/7', [
            'data' => [
                'content' => [
                    'topics' => [],
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->seeTopicNames($I, []);
    }

    public function testTopicNotAllowedToCreate(ApiTester $I)
    {
        $I->wantTo('see that nothing is saved when a topic does not exist and cannot be created');
        $I->amUser2();
        $I->haveHttpHeader('Content-Type', 'application/json');

        $I->sendPost('post/container/4', [
            'data' => [
                'message' => 'Post by member from API test',
                'content' => [
                    'topics' => [
                        ['name' => 'Test topic from container 4'],
                    ],
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        $this->seeTopicNames($I, ['Test topic from container 4']);
        $postId = $I->grabDataFromResponseByJsonPath('id')[0];

        $postCount = Post::find()->count();

        $I->sendPost('post/container/4', [
            'data' => [
                'message' => 'Post with unknown topic from API test',
                'content' => [
                    'topics' => [
                        ['name' => 'Test topic from container 4'],
                        ['name' => 'Unknown topic from API test'],
                    ],
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeResponseContainsJson(['post' => ['topics' => ['Topic "Unknown topic from API test" does not exist and you are not allowed to create it!']]]);
        Assert::assertEquals($postCount, Post::find()->count());
        Assert::assertNull(Topic::findOne(['name' => 'Unknown topic from API test']));

        $I->sendPut('post/' . $postId, [
            'data' => [
                'message' => 'Updated post with unknown topic from API test',
                'content' => [
                    'topics' => [
                        ['name' => 'Unknown topic from API test'],
                    ],
                ],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $post = Post::findOne(['id' => $postId]);
        Assert::assertSame('Post by member from API test', $post->message);
        Assert::assertSame(
            ['Test topic from container 4'],
            array_map(fn(Topic $topic) => $topic->name, Topic::findByContent($post->content)->all()),
        );
    }

    public function testFindByContainerWithGlobalTopic(ApiTester $I)
    {
        $I->wantTo('find posts by container and a global topic');
        $I->amAdmin();

        $this->createGlobalTopic('Global test topic');
        (new ContentTagService(Post::findOne(['id' => 8])->content))
            ->addTag(Topic::findOne(['name' => 'Global test topic']));

        $I->seePaginationGetResponse('post/container/4', $this->getRecordDefinitions([8]), [], ['topics' => 'Global test topic']);
    }

    private function createGlobalTopic(string $name): void
    {
        $topic = new Topic(['name' => $name]);
        Assert::assertTrue($topic->save());
    }

    private function seeTopicNames(ApiTester $I, array $expectedNames): void
    {
        $postId = $I->grabDataFromResponseByJsonPath('id')[0];
        $content = Post::findOne(['id' => $postId])->content;

        $topicNames = array_map(fn(Topic $topic) => $topic->name, Topic::findByContent($content)->all());
        Assert::assertEqualsCanonicalizing($expectedNames, $topicNames);

        $responseTopicNames = $I->grabDataFromResponseByJsonPath('content.topics[*].name');
        Assert::assertEqualsCanonicalizing($expectedNames, $responseTopicNames);
    }

    public function testUpdate(ApiTester $I)
    {
        $I->wantTo('update a post');
        $I->amAdmin();

        $I->sendPut('post/1', [
            'data' => [
                'message' => 'Updated message for Post 1',
            ],
        ]);
        $I->seeSuccessResponseContainsJson($this->getRecordDefinition(1));

        $I->sendPut('post/123');
        $I->seeNotFoundMessage('Request object not found!');
    }

    public function testUpdateWithoutPermission(ApiTester $I)
    {
        $I->wantTo('update a post by user without permission');
        $I->amUser1();

        $I->sendPut('post/1');
        $I->seeForbiddenMessage('You are not allowed to update this content!');
    }

    public function testPinAndUnpin(ApiTester $I)
    {
        $I->wantTo('pin and unpin a post');
        $I->amAdmin();
        $I->haveHttpHeader('Content-Type', 'application/json');

        $postId = $this->createPost($I);

        $this->sendPinned($I, $postId, 1);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertTrue($this->isPinned($postId));

        $this->sendPinned($I, $postId, 0);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFalse($this->isPinned($postId));

        // Archiving unpins the post, so the unpinning in the same request has nothing left to do
        $this->sendPinned($I, $postId, 1);
        $I->sendPut('post/' . $postId, [
            'data' => [
                'message' => 'Post from API test',
                'content' => ['metadata' => ['archived' => 1, 'pinned' => 0]],
            ],
        ]);
        $I->seeResponseCodeIs(HttpCode::OK);
        Assert::assertFalse($this->isPinned($postId));
        Assert::assertTrue(Post::findOne(['id' => $postId])->content->isArchived());
    }

    public function testPinAndUnpinWithoutPermission(ApiTester $I)
    {
        $I->wantTo('see that the author of a post cannot pin or unpin it without the permission');
        $I->amUser2();
        $I->haveHttpHeader('Content-Type', 'application/json');

        $postId = $this->createPost($I);

        // The author may send the metadata back unchanged
        $this->sendPinned($I, $postId, 0);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->sendPinned($I, $postId, 1);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeResponseContainsJson(['post' => ['pinned' => ['You cannot pin the Content!']]]);
        Assert::assertFalse($this->isPinned($postId));

        // Pinned by a space administrator
        Post::findOne(['id' => $postId])->content->pin();

        $this->sendPinned($I, $postId, 1);
        $I->seeResponseCodeIs(HttpCode::OK);

        $this->sendPinned($I, $postId, 0);
        $I->seeResponseCodeIs(HttpCode::BAD_REQUEST);
        $I->seeResponseContainsJson(['post' => ['pinned' => ['You cannot unpin the Content!']]]);
        Assert::assertTrue($this->isPinned($postId));
    }

    private function createPost(ApiTester $I): int
    {
        $I->sendPost('post/container/4', ['data' => ['message' => 'Post from API test']]);
        $I->seeResponseCodeIs(HttpCode::OK);

        return $I->grabDataFromResponseByJsonPath('id')[0];
    }

    private function sendPinned(ApiTester $I, int $postId, int $pinned): void
    {
        $I->sendPut('post/' . $postId, [
            'data' => [
                'message' => 'Post from API test',
                'content' => ['metadata' => ['pinned' => $pinned]],
            ],
        ]);
    }

    private function isPinned(int $postId): bool
    {
        return Post::findOne(['id' => $postId])->content->isPinned();
    }

    public function testDelete(ApiTester $I)
    {
        $I->wantTo('delete a post');
        $I->amAdmin();

        $I->sendDelete('post/1');
        $I->seeSuccessMessage('Successfully deleted!');

        $I->sendDelete('post/123');
        $I->seeNotFoundMessage('Content record not found!');
    }

    public function testDeletedPostIsNotAccessible(ApiTester $I)
    {
        $I->wantTo('see that a deleted post cannot be viewed or changed');
        $I->amAdmin();

        $I->sendDelete('post/1');
        $I->seeSuccessMessage('Successfully deleted!');

        $I->sendGet('post/1');
        $I->seeNotFoundMessage('Requested content not found!');

        $I->sendPut('post/1', ['data' => ['message' => 'Updated deleted post']]);
        $I->seeNotFoundMessage('Request object not found!');

        $I->sendDelete('post/1');
        $I->seeNotFoundMessage('Content record not found!');
    }

}
