<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2018 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\rest;

use humhub\components\api\AuthMethodsEvent;
use humhub\components\Event;
use humhub\modules\activity\models\Activity;
use humhub\modules\comment\models\Comment;
use humhub\modules\file\models\File;
use humhub\modules\friendship\models\Friendship;
use humhub\modules\legal\events\UserDataCollectionEvent;
use humhub\modules\like\models\Like;
use humhub\modules\notification\models\Notification;
use humhub\modules\post\models\Post;
use humhub\modules\rest\components\auth\AuthMethods;
use humhub\modules\rest\definitions\ActivityDefinitions;
use humhub\modules\rest\definitions\CommentDefinitions;
use humhub\modules\rest\definitions\FileDefinitions;
use humhub\modules\rest\definitions\InviteDefinitions;
use humhub\modules\rest\definitions\LikeDefinitions;
use humhub\modules\rest\definitions\NotificationDefinitions;
use humhub\modules\rest\definitions\PostDefinitions;
use humhub\modules\rest\definitions\SpaceDefinitions;
use humhub\modules\rest\definitions\UserDefinitions;
use humhub\modules\rest\models\Invite;
use humhub\modules\space\models\Membership;
use humhub\modules\space\models\Space;
use humhub\modules\user\events\UserEvent;
use humhub\modules\user\models\Auth;
use humhub\modules\user\models\Follow;
use humhub\modules\user\models\Group;
use humhub\modules\user\models\Mentioning;
use humhub\modules\user\models\Password;
use humhub\modules\user\models\User;
use Yii;
use yii\db\AfterSaveEvent;

class Events
{
    /**
     * Rotates the auth key when an account stops being active, so JWTs issued before
     * stay invalid after the account is enabled again.
     */
    public static function onUserAfterUpdate(AfterSaveEvent $event)
    {
        /* @var User $user */
        $user = $event->sender;

        if (
            isset($event->changedAttributes['status'])
            && (int)$event->changedAttributes['status'] === User::STATUS_ENABLED
            && (int)$user->status !== User::STATUS_ENABLED
        ) {
            self::rotateAuthKey($user);
        }
    }

    /**
     * A soft delete sets the status without triggering User::EVENT_AFTER_UPDATE.
     */
    public static function onUserBeforeSoftDelete(UserEvent $event)
    {
        self::rotateAuthKey($event->user);
    }

    /**
     * Core rotates the key via `$user->save()`, which silently fails if the user does not validate.
     */
    public static function onPasswordAfterInsert(AfterSaveEvent $event)
    {
        /* @var Password $password */
        $password = $event->sender;

        if ($password->user !== null) {
            self::rotateAuthKey($password->user);
        }
    }

    private static function rotateAuthKey(User $user): void
    {
        $user->updateAttributes(['auth_key' => Yii::$app->security->generateRandomString(32)]);
    }

    public static function onBeforeRequest($event)
    {
        // The bare `/rest/...` URL space is reserved for the admin config pages and an
        // explicit catch-all. These rules must be registered for EVERY request (not only
        // `api/` requests): otherwise a bare `/rest/<controller>/<action>` URL falls through
        // to Yii's default routing and resolves straight to a REST controller action — an
        // unconstrained, CSRF-exempt plain GET (the same reasoning behind core's own
        // off-prefix guard, see the defence-in-depth check in BaseController::beforeAction()).
        Yii::$app->urlManager->addRules([

            // API Config (a regular web controller with admin access rules and CSRF validation)
            ['pattern' => 'rest/admin/<action:[\w-]+>', 'route' => 'rest/admin/<action>', 'verb' => ['POST', 'GET']],

            // Catch all to ensure verbs
            ['pattern' => 'rest/<tmpParam:.*>', 'route' => 'rest/error/notfound'],

        ], true);

        // Only prepare if API request
        if (!str_starts_with(Yii::$app->request->pathInfo, 'api/')) {
            return;
        }

        // JSON for all API requests except the API configuration
        if (substr(Yii::$app->request->pathInfo, 0, 9) != 'rest/admin') {
            Yii::$app->response->format = 'json';
        }

        /* @var Module $module */
        $module = Yii::$app->getModule('rest');
        $module->addRules([

            // Auth
            ['pattern' => 'auth/login', 'route' => 'rest/auth/auth/index', 'verb' => ['POST']],
            ['pattern' => 'auth/impersonate', 'route' => 'rest/auth/auth/impersonate', 'verb' => ['POST']],
            ['pattern' => 'auth/current', 'route' => 'rest/auth/auth/current', 'verb' => ['GET', 'HEAD']],

            // User: Default Controller
            ['pattern' => 'user/', 'route' => 'rest/user/user/index', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'user/get-by-username', 'route' => 'rest/user/user/get-by-username', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'user/get-by-email', 'route' => 'rest/user/user/get-by-email', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'user/get-by-authclient', 'route' => 'rest/user/user/get-by-authclient', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'user/<id:\d+>', 'route' => 'rest/user/user/view', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'user/<id:\d+>', 'route' => 'rest/user/user/update', 'verb' => ['PUT', 'PATCH']],
            ['pattern' => 'user/<id:\d+>', 'route' => 'rest/user/user/delete', 'verb' => ['DELETE']],
            ['pattern' => 'user/full/<id:\d+>', 'route' => 'rest/user/user/hard-delete', 'verb' => ['DELETE']],
            ['pattern' => 'user/', 'route' => 'rest/user/user/create', 'verb' => 'POST'],
            ['pattern' => 'user/<id:\d+>/auth-client', 'route' => 'rest/user/user/add-auth-client', 'verb' => 'POST'],

            // User: Group Controller
            ['pattern' => 'user/group', 'route' => 'rest/user/group/index', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'user/group', 'route' => 'rest/user/group/create', 'verb' => 'POST'],
            ['pattern' => 'user/group/<id:\d+>', 'route' => 'rest/user/group/view', 'verb' => ['GET']],
            ['pattern' => 'user/group/<id:\d+>', 'route' => 'rest/user/group/update', 'verb' => ['PUT', 'PATCH']],
            ['pattern' => 'user/group/<id:\d+>', 'route' => 'rest/user/group/delete', 'verb' => ['DELETE']],
            ['pattern' => 'user/group/<id:\d+>/member', 'route' => 'rest/user/group/members', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'user/group/<id:\d+>/member', 'route' => 'rest/user/group/member-add', 'verb' => ['PUT', 'PATCH']],
            ['pattern' => 'user/group/<id:\d+>/member', 'route' => 'rest/user/group/member-remove', 'verb' => ['DELETE']],

            // User: Invite Controller
            ['pattern' => 'user/invite', 'route' => 'rest/user/invite/index', 'verb' => 'POST'],
            ['pattern' => 'user/invite', 'route' => 'rest/user/invite/list', 'verb' => 'GET'],
            ['pattern' => 'user/invite/<id:\d+>', 'route' => 'rest/user/invite/cancel', 'verb' => 'DELETE'],
            ['pattern' => 'user/invite/<id:\d+>', 'route' => 'rest/user/invite/resend', 'verb' => 'PATCH'],

            // User: Session Controller
            ['pattern' => 'user/session/all/<id:\d+>', 'route' => 'rest/user/session/delete-from-user', 'verb' => 'DELETE'],

            // Space: Default Controller
            ['pattern' => 'space/', 'route' => '/rest/space/space/index', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'space/<id:\d+>', 'route' => '/rest/space/space/view', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'space/', 'route' => '/rest/space/space/create', 'verb' => 'POST'],
            ['pattern' => 'space/<id:\d+>', 'route' => '/rest/space/space/update', 'verb' => ['PUT', 'PATCH']],
            ['pattern' => 'space/<id:\d+>', 'route' => '/rest/space/space/delete', 'verb' => 'DELETE'],
            ['pattern' => 'space/<id:\d+>/owner', 'route' => '/rest/space/space/change-owner', 'verb' => ['PUT', 'PATCH']],

            // Space: Archive Controller
            ['pattern' => 'space/<id:\d+>/archive', 'route' => '/rest/space/archive/archive', 'verb' => 'PATCH'],
            ['pattern' => 'space/<id:\d+>/unarchive', 'route' => '/rest/space/archive/unarchive', 'verb' => 'PATCH'],

            // Space: Membership Controller
            ['pattern' => 'space/<spaceId:\d+>/membership', 'route' => '/rest/space/membership/index', 'verb' => 'GET'],
            ['pattern' => 'space/<spaceId:\d+>/membership/<userId:\d+>', 'route' => '/rest/space/membership/create', 'verb' => 'POST'],
            ['pattern' => 'space/<spaceId:\d+>/membership/<userId:\d+>/role', 'route' => '/rest/space/membership/role', 'verb' => ['PUT', 'PATCH']],
            ['pattern' => 'space/<spaceId:\d+>/membership/<userId:\d+>', 'route' => '/rest/space/membership/delete', 'verb' => 'DELETE'],

            // Content
            ['pattern' => 'content/find-by-container/<id:\d+>', 'route' => 'rest/content/content/find-by-container', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'content/container', 'route' => 'rest/content/container/list', 'verb' => 'GET'],
            ['pattern' => 'content/<id:\d+>', 'route' => 'rest/content/content/view', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'content/<id:\d+>', 'route' => 'rest/content/content/delete', 'verb' => 'DELETE'],
            //['pattern' => 'content/pin/<id:\d+>', 'route' => 'api/user/content/pin', 'verb' => 'POST'],
            //['pattern' => 'content/unpin/<id:\d+>', 'route' => 'api/user/content/unpin', 'verb' => 'POST'],
            //['pattern' => 'content/archive/<id:\d+>', 'route' => 'api/user/content/archive', 'verb' => 'POST'],
            //['pattern' => 'content/unarchive/<id:\d+>', 'route' => 'api/user/content/unarchive', 'verb' => 'POST'],

            // Comment
            ['pattern' => 'comment', 'route' => 'rest/comment/comment/create', 'verb' => 'POST'],
            ['pattern' => 'comment/<id:\d+>', 'route' => 'rest/comment/comment/view', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'comment/<id:\d+>', 'route' => 'rest/comment/comment/update', 'verb' => ['PUT', 'PATCH']],
            ['pattern' => 'comment/<id:\d+>', 'route' => 'rest/comment/comment/delete', 'verb' => 'DELETE'],
            ['pattern' => 'comment/content/<id:\d+>', 'route' => 'rest/comment/comment/find-by-content', 'verb' => 'GET'],
            ['pattern' => 'comment/parent/<id:\d+>', 'route' => 'rest/comment/comment/find-by-parent', 'verb' => 'GET'],

            // Like
            ['pattern' => 'like/<id:\d+>', 'route' => 'rest/like/like/view', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'like/<id:\d+>', 'route' => 'rest/like/like/delete', 'verb' => 'DELETE'],
            ['pattern' => 'like/find-by-object', 'route' => 'rest/like/like/find-by-object', 'verb' => 'GET'],

            // Post
            ['pattern' => 'post/', 'route' => 'rest/post/post/find', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'post/<id:\d+>', 'route' => 'rest/post/post/view', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'post/<id:\d+>', 'route' => 'rest/post/post/update', 'verb' => ['PUT', 'PATCH']],
            ['pattern' => 'post/<id:\d+>', 'route' => 'rest/post/post/delete', 'verb' => ['DELETE']],
            ['pattern' => 'post/<id:\d+>/upload-files', 'route' => 'rest/post/post/attach-files', 'verb' => 'POST'],
            ['pattern' => 'post/container/<containerId:\d+>', 'route' => 'rest/post/post/create', 'verb' => 'POST'],
            ['pattern' => 'post/container/<containerId:\d+>', 'route' => 'rest/post/post/find-by-container', 'verb' => 'GET'],

            // Topic
            ['pattern' => 'topic/', 'route' => 'rest/topic/topic/index', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'topic/<id:\d+>', 'route' => 'rest/topic/topic/view', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'topic/<id:\d+>', 'route' => 'rest/topic/topic/update', 'verb' => ['PUT', 'PATCH']],
            ['pattern' => 'topic/<id:\d+>', 'route' => 'rest/topic/topic/delete', 'verb' => ['DELETE']],
            ['pattern' => 'topic/container/<containerId:\d+>', 'route' => 'rest/topic/topic/create', 'verb' => 'POST'],
            ['pattern' => 'topic/container/<containerId:\d+>', 'route' => 'rest/topic/topic/find-by-container', 'verb' => 'GET'],

            // Activity
            ['pattern' => 'activity/', 'route' => 'rest/activity/activity/index', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'activity/<id:\d+>', 'route' => 'rest/activity/activity/view', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'activity/container/<containerId:\d+>', 'route' => 'rest/activity/activity/find-by-container', 'verb' => ['GET', 'HEAD']],

            // Notification
            ['pattern' => 'notification/', 'route' => 'rest/notification/notification/index', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'notification/send-custom/', 'route' => 'rest/notification/notification/send-custom', 'verb' => ['POST']],
            ['pattern' => 'notification/unseen/', 'route' => 'rest/notification/notification/unseen', 'verb' => ['GET', 'HEAD']],
            ['pattern' => 'notification/mark-as-seen/', 'route' => 'rest/notification/notification/mark-as-seen', 'verb' => ['PATCH']],
            ['pattern' => 'notification/<id:\d+>', 'route' => 'rest/notification/notification/view', 'verb' => ['GET', 'HEAD']],

            // File
            ['pattern' => 'file/download/<id:\d+>', 'route' => 'rest/file/file/download', 'verb' => ['GET', 'HEAD']],

        ]);

        Event::trigger(Module::class, Module::EVENT_REST_API_ADD_RULES);
    }

    /**
     * Contributes this module's authentication methods to every API controller of the
     * platform, so the core endpoints (`/api/v2`) can be called with a token too - see
     * {@see AuthMethods} for the list and `docs/api-stack.md` for the model. Core appends its own
     * session authentication after them, keeping the "token wins" ordering intact.
     *
     * @since 0.13
     */
    public static function onCollectApiAuthMethods(AuthMethodsEvent $event): void
    {
        $event->authMethods = array_merge($event->authMethods, AuthMethods::collect());
    }

    private static function addModuleNotFoundRoutes($moduleId)
    {
        /* @var Module $module */
        $module = Yii::$app->getModule('rest');
        $module->addRules([
            ['pattern' => $moduleId, 'route' => "rest/{$moduleId}/{$moduleId}/not-supported"],
            ['pattern' => "{$moduleId}/<tmpParam:.*>", 'route' => "rest/{$moduleId}/{$moduleId}/not-supported"],
        ]);
    }

    public static function onLegalModuleUserDataExport(UserDataCollectionEvent $event)
    {
        $event->addExportData('user', UserDefinitions::getUser($event->user));

        $event->addExportData('password', array_map(UserDefinitions::getPassword(...), Password::findAll(['user_id' => $event->user->id])));

        $event->addExportData('friendship', array_map(UserDefinitions::getFriendship(...), Friendship::findAll(['user_id' => $event->user->id])));

        $event->addExportData('mentioning', array_map(UserDefinitions::getMentioning(...), Mentioning::findAll(['user_id' => $event->user->id])));

        $event->addExportData('user-follow', array_map(UserDefinitions::getUserFollow(...), Follow::findAll(['user_id' => $event->user->id])));

        $event->addExportData('auth', array_map(UserDefinitions::getUserAuth(...), Auth::findAll(['user_id' => $event->user->id])));

        $event->addExportData('group', array_map(UserDefinitions::getGroup(...), Group::find()
            ->innerJoin('group_user', 'group_user.group_id = group.id')
            ->where(['group_user.user_id' => $event->user->id])
            ->all()));

        $event->addExportData('post', array_map(PostDefinitions::getPost(...), Post::findAll(['created_by' => $event->user->id])));

        $event->addExportData('comment', array_map(CommentDefinitions::getComment(...), Comment::findAll(['created_by' => $event->user->id])));

        $event->addExportData('like', array_map(LikeDefinitions::getLike(...), Like::findAll(['created_by' => $event->user->id])));

        $event->addExportData('activity', array_map(ActivityDefinitions::getActivity(...), Activity::find()
            ->where(['content.created_by' => $event->user->id])
            ->all()));

        $event->addExportData('invite', array_map(InviteDefinitions::getInvite(...), Invite::findAll(['created_by' => $event->user->id])));

        $event->addExportData('notification', NotificationDefinitions::getNotifications(Notification::findAll(['user_id' => $event->user->id])));

        $event->addExportData('space', array_map(SpaceDefinitions::getSpace(...), Space::findAll(['created_by' => $event->user->id])));

        $event->addExportData('space-membership', array_map(SpaceDefinitions::getSpaceMembership(...), Membership::findAll(['user_id' => $event->user->id])));

        $files = File::findAll(['created_by' => $event->user->id]);
        $event->addExportData('file', array_map(FileDefinitions::getFile(...), $files));

        foreach ($files as $file) {
            $event->addExportFile($file->file_name, $file);
        }
    }
}
