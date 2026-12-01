<?php

/**
 * @link https://www.humhub.org/
 * @copyright Copyright (c) 2019 HumHub GmbH & Co. KG
 * @license https://www.humhub.com/licences
 */

namespace humhub\modules\rest\controllers\auth;

use Firebase\JWT\JWT;
use humhub\modules\rest\components\auth\JwtAuth;
use humhub\modules\rest\components\BaseController;
use humhub\modules\rest\definitions\UserDefinitions;
use humhub\modules\rest\models\ConfigureForm;
use humhub\modules\rest\models\ImpersonateAuthToken;
use humhub\modules\rest\models\JwtAuthForm;
use humhub\modules\user\models\forms\Login;
use humhub\modules\user\models\User;
use humhub\modules\user\services\AuthClientService;
use Yii;
use yii\web\ForbiddenHttpException;
use yii\web\JsonParser;
use yii\web\NotFoundHttpException;

class AuthController extends BaseController
{
    public function beforeAction($action)
    {
        if (in_array($action->id, ['current', 'impersonate'])) {
            return parent::beforeAction($action);
        }

        Yii::$app->response->format = 'json';
        Yii::$app->request->setBodyParams(null);
        Yii::$app->request->parsers['application/json'] = JsonParser::class;

        return true;
    }

    public function actionIndex()
    {
        if (!ConfigureForm::getInstance()->enableJwtAuth) {
            throw new NotFoundHttpException();
        }

        $user = static::authByUserAndPassword(Yii::$app->request->post('username'), Yii::$app->request->post('password'));

        if ($user === null) {
            return $this->returnError(400, 'Wrong username or password');
        }

        if (!static::isUserEnabled($user)) {
            return $this->returnError(401, 'Invalid user!');
        }

        $issuedAt = time();
        $data = [
            'iat' => $issuedAt,
            'iss' => Yii::$app->settings->get('baseUrl'),
            'nbf' => $issuedAt,
            'uid' => $user->id,
            'email' => $user->email,
        ];

        $config = JwtAuthForm::getInstance();
        $data['auth_key_hash'] = JwtAuth::hashAuthKey($user, $config->jwtKey);
        if (!empty($config->jwtExpire)) {
            $data['exp'] = $issuedAt + (int)$config->jwtExpire;
        }

        $jwt = JWT::encode($data, $config->jwtKey, 'HS512');

        return $this->returnSuccess('Success', 200, [
            'auth_token' => $jwt,
            'expired_at' => (!isset($data['exp'])) ? 0 : $data['exp'],
        ]);
    }


    public static function authByUserAndPassword($username, $password)
    {
        $login = new Login();
        if (!$login->load(['username' => (string)$username, 'password' => (string)$password], '') || !$login->validate()) {
            return null;
        }

        $authClientService = new AuthClientService($login->authClient);

        $user = $authClientService->getUser();

        $user ??= $authClientService->createUser();

        return $user;
    }

    /**
     * Get current User details
     *
     * @return array
     */
    public function actionCurrent()
    {
        $user = User::findOne(['id' => Yii::$app->user->id]);
        if ($user === null) {
            return $this->returnError(404, 'User not found!');
        }

        return UserDefinitions::getUser($user);
    }

    public function actionImpersonate()
    {
        if (!Yii::$app->user->isAdmin()) {
            throw new ForbiddenHttpException();
        }

        $user = User::findOne(['id' => Yii::$app->request->getBodyParam('userId')]);

        if ($user === null) {
            throw new NotFoundHttpException();
        }

        if ($token = ImpersonateAuthToken::findOne(['user_id' => $user->id])) {
            $token->delete();
        }

        $token = new ImpersonateAuthToken();
        $token->user_id = $user->id;
        $token->save();
        $token->refresh();

        return [
            'token' => $token->token,
            'expires' => strtotime($token->expiration),
        ];
    }
}
