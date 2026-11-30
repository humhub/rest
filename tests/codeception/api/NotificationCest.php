<?php

namespace rest\api;

use humhub\modules\content\notifications\ContentCreated;
use humhub\modules\notification\models\Notification;
use humhub\modules\post\models\Post;
use humhub\modules\rest\definitions\NotificationDefinitions;
use humhub\modules\rest\notifications\CustomTextNotification;
use humhub\modules\space\models\Space;
use humhub\modules\user\models\User;
use PHPUnit\Framework\Assert;
use rest\ApiTester;
use tests\codeception\_support\HumHubApiTestCest;
use Yii;

class NotificationCest extends HumHubApiTestCest
{
    protected $recordModelClass = Notification::class;
    protected $recordDefinitionFunction = [NotificationDefinitions::class, 'getNotification'];

    public function testList(ApiTester $I)
    {
        $I->wantTo('see all notifications');
        $I->amAdmin();

        $I->seePaginationGetResponse('notification', $this->getRecordDefinitions([1,3,4]), ['perPage' => 10]);
    }

    public function testUnseen(ApiTester $I)
    {
        $I->wantTo('see the unseen notifications');
        $I->amAdmin();

        $I->seePaginationGetResponse('notification/unseen', $this->getRecordDefinitions([1,3]), ['perPage' => 10]);
    }

    public function testView(ApiTester $I)
    {
        $I->wantTo('see a notification by id');
        $I->amAdmin();

        $I->sendGet('notification/1');
        $I->seeSuccessResponseContainsJson($this->getRecordDefinition(1));

        $I->sendGet('notification/2');
        $I->seeNotFoundMessage('Notification not found');

        $I->sendGet('notification/3');
        $I->seeSuccessResponseContainsJson($this->getRecordDefinition(3));

        $I->sendGet('notification/123');
        $I->seeNotFoundMessage('Notification not found');
    }

    public function testViewAfterRemovalFromPrivateSpace(ApiTester $I)
    {
        $I->wantTo('not see a notification about content which is no longer viewable');
        // Created without an API request, so all requests of this test are sent by the recipient
        $author = User::findOne(['id' => 1]);
        Yii::$app->user->setIdentity($author);

        $space = Space::findOne(['id' => 5]);
        $post = new Post($space, ['message' => 'Post in a private space']);
        Assert::assertTrue($post->save());

        $recipient = User::findOne(['id' => 2]);
        $notification = ContentCreated::instance()->from($author)->about($post);
        Assert::assertTrue($notification->saveRecord($recipient));
        $id = $notification->record->id;

        $I->amUser1();
        $I->sendGet('notification/' . $id);
        $I->seeSuccessResponseContainsJson(['id' => $id]);

        $space->removeMember($recipient->id);

        $I->sendGet('notification/' . $id);
        $I->seeNotFoundMessage('Notification not found');
    }

    public function testMarkAsSeen(ApiTester $I)
    {
        $I->wantTo('mark a notification as seen');
        $I->amAdmin();

        $I->sendPatch('notification/mark-as-seen');
        $I->seeSuccessMessage('All notifications successfully marked as seen');
    }

    public function testSendCustom(ApiTester $I)
    {
        $I->wantTo('send a custom text notification to a user');
        $I->amAdmin();

        $I->sendPost('notification/send-custom', [
            'userId' => 2,
            'text' => 'API custom notification',
            'url' => 'https://example.com/custom',
        ]);
        $I->seeSuccessMessage('Notification successfully sent');
        $I->seeRecord(Notification::class, [
            'class' => CustomTextNotification::class,
            'user_id' => 2,
            'originator_user_id' => 1,
            'module' => 'rest',
        ]);
    }

    public function testSendCustomValidation(ApiTester $I)
    {
        $I->wantTo('validate custom notification payload');
        $I->amAdmin();

        $I->sendPost('notification/send-custom', [
            'userId' => 5,
            'text' => 'API custom notification',
            'url' => 'https://example.com/custom',
        ]);
        $I->seeValidationMessage('User Id is invalid.');

        $I->sendPost('notification/send-custom', [
            'userId' => 123,
            'text' => 'API custom notification',
            'url' => 'https://example.com/custom',
        ]);
        $I->seeValidationMessage('User Id is invalid.');

        $I->sendPost('notification/send-custom', [
            'userId' => 2,
            'text' => 'API custom notification',
            'url' => '',
        ]);
        $I->seeValidationMessage('Url cannot be blank.');
    }
}
