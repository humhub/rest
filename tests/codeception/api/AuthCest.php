<?php

namespace rest\api;

use Codeception\Util\HttpCode;
use Firebase\JWT\JWT;
use humhub\modules\rest\models\JwtAuthForm;
use humhub\modules\user\models\Password;
use humhub\modules\user\models\User;
use PHPUnit\Framework\Assert;
use rest\ApiTester;
use tests\codeception\_support\HumHubApiTestCest;
use Yii;

class AuthCest extends HumHubApiTestCest
{
    public function testLoginWrong(ApiTester $I)
    {
        $I->wantTo('login with wrong username/password');

        $I->sendPost('auth/login');
        $I->seeBadMessage('Wrong username or password');

        $I->sendPost('auth/login', ['username' => 'wrong_login']);
        $I->seeBadMessage('Wrong username or password');

        $I->sendPost('auth/login', ['username' => 'admin', 'password' => 'wrong_password']);
        $I->seeBadMessage('Wrong username or password');
    }

    public function testLoginAdmin(ApiTester $I)
    {
        $I->wantTo('login Admin');
        $I->sendPost('auth/login', ['username' => 'admin', 'password' => 'admin&humhub@PASS%worD!']);
        $I->seeSuccessMessage('Success');
    }

    public function testLoginUser(ApiTester $I)
    {
        $I->wantTo('login User3');
        $I->sendPost('auth/login', ['username' => 'User3', 'password' => 'user^humhub@PASS%worD!']);
        $I->seeSuccessMessage('Success');
    }

    public function testLoginByEmail(ApiTester $I)
    {
        $I->wantTo('login by email');
        $I->sendPost('auth/login', ['username' => 'user1@example.com', 'password' => 'user^humhub@PASS%worD!']);
        $I->seeSuccessMessage('Success');
    }

    public function testLoginByJwtBearerToken(ApiTester $I)
    {
        $I->wantTo('login by Basic auth and JWT bearer token');

        $I->sendPost('auth/login', ['username' => 'User3', 'password' => 'user^humhub@PASS%worD!']);
        $I->seeSuccessMessage('Success');
        [$auth_token] = $I->grabDataFromResponseByJsonPath('auth_token');

        $I->sendGet('auth/current');
        $I->seeCodeResponseContainsJson(HttpCode::UNAUTHORIZED, ['message' => 'Your request was made with invalid credentials.']);

        $I->amBearerAuthenticated($auth_token);
        $I->sendGet('auth/current');
        $I->seeSuccessResponseContainsJson($I->getUserDefinition('User3'));
    }

    public function testJwtIsRevokedByPasswordChange(ApiTester $I)
    {
        $I->wantTo('see that a password change revokes the JWT');
        $token = $this->loginUser3($I);

        $password = new Password();
        $password->user_id = $this->findUser3()->id;
        $password->setPassword('changed^humhub@PASS%worD!');
        Assert::assertTrue($password->save(false));

        $this->seeTokenIsRejected($I, $token);
    }

    public function testJwtIsRejectedForUserWithoutApiAccess(ApiTester $I)
    {
        $I->wantTo('see that removing the API access rejects the JWT');
        $token = $this->loginUser3($I);

        Yii::$app->getModule('rest')->settings->set('enabledForAllUsers', false);

        $this->seeTokenIsRejected($I, $token);

        Yii::$app->getModule('rest')->settings->setSerialized('enabledUsers', [$this->findUser3()->guid]);
        $I->amBearerAuthenticated($token);
        $I->sendGet('auth/current');
        $I->seeSuccessResponseContainsJson($I->getUserDefinition('User3'));
    }

    public function testJwtStaysRevokedAfterReactivation(ApiTester $I)
    {
        $I->wantTo('see that a deactivation revokes the JWT for good');
        $token = $this->loginUser3($I);

        $this->setUser3Status(User::STATUS_DEACTIVATED);
        $this->seeTokenIsRejected($I, $token);

        $this->setUser3Status(User::STATUS_ENABLED);
        $this->seeTokenIsRejected($I, $token);

        $newToken = $this->loginUser3($I);
        $I->amBearerAuthenticated($newToken);
        $I->sendGet('auth/current');
        $I->seeSuccessResponseContainsJson($I->getUserDefinition('User3'));
    }

    public function testNoJwtForDeactivatedUser(ApiTester $I)
    {
        $I->wantTo('see that a deactivated user gets no JWT');
        $this->setUser3Status(User::STATUS_DEACTIVATED);

        $I->sendPost('auth/login', ['username' => 'User3', 'password' => 'user^humhub@PASS%worD!']);
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
        $I->dontSeeResponseJsonMatchesJsonPath('$.auth_token');
    }

    public function testJwtWithoutAuthKeyClaimIsRejected(ApiTester $I)
    {
        $I->wantTo('see that a JWT without the auth key claim is rejected');
        // Makes sure the JWT key exists
        $this->loginUser3($I);

        $token = JWT::encode(['uid' => $this->findUser3()->id], JwtAuthForm::getInstance()->jwtKey, 'HS512');

        $this->seeTokenIsRejected($I, $token);
    }

    public function testLoginByBearerAccessToken(ApiTester $I)
    {
        $accessToken = '_sB714dci3pUh6FZw5BFA0wB2ri5TfQ-dxs32iaK920BI1eHn7SX0UphARYr4J-duJbF-ZuULdjOuqc1DSH3DB';

        $I->wantTo('login by Bearer Access Token');

        $I->amBearerAuthenticated($accessToken);
        $I->sendGet('auth/current');
        $I->seeSuccessResponseContainsJson($I->getUserDefinition('User1'));
    }

    public function testLoginByQueryParamBearerAccessToken(ApiTester $I)
    {
        $accessToken = '_sB714dci3pUh6FZw5BFA0wB2ri5TfQ-dxs32iaK920BI1eHn7SX0UphARYr4J-duJbF-ZuULdjOuqc1DSH3DB';

        $I->wantTo('login by Bearer Access Token');

        $I->sendGet("auth/current?access-token=$accessToken");
        $I->seeSuccessResponseContainsJson($I->getUserDefinition('User1'));
    }

    public function testCurrent(ApiTester $I)
    {
        $I->wantTo('see current logged in Admin');
        $I->amAdmin();
        $I->sendGet('auth/current');
        $I->seeSuccessResponseContainsJson($I->getUserDefinition('Admin'));
    }

    public function testImpersonateByAdmin(ApiTester $I)
    {
        $I->wantTo('Check Impersonate by Admin');
        // Login as Admin by token
        // NOTE: Don't use $I->amAdmin() here because it doesn't allow to use Authorization by Impersonate below
        $I->sendPOST('auth/login', ['username' => 'Admin', 'password' => 'admin&humhub@PASS%worD!']);
        $I->canSeeResponseCodeIs(200);
        [$adminToken] = $I->grabDataFromResponseByJsonPath('auth_token');
        $I->amBearerAuthenticated($adminToken);
        $I->sendGet('auth/current');
        $I->seeSuccessResponseContainsJson($I->getUserDefinition('Admin'));

        // Login as impersonated user 2
        $I->sendPost('auth/impersonate', ['userId' => 2]);
        $I->canSeeResponseCodeIs(200);
        [$auth_token] = $I->grabDataFromResponseByJsonPath('token');
        $I->haveHttpHeader('Authorization', "Impersonate $auth_token");
        $I->sendGet('auth/current');
        $I->seeSuccessResponseContainsJson($I->getUserDefinition('User1'));
    }

    public function testImpersonateByUser(ApiTester $I)
    {
        $I->wantTo('Check Impersonate by User');
        $I->amUser1();
        $I->sendPost('auth/impersonate', ['userId' => 2]);
        $I->canSeeResponseCodeIs(403);
    }

    private function loginUser3(ApiTester $I): string
    {
        $I->deleteHeader('Authorization');
        $I->sendPost('auth/login', ['username' => 'User3', 'password' => 'user^humhub@PASS%worD!']);
        $I->seeSuccessMessage('Success');
        [$token] = $I->grabDataFromResponseByJsonPath('auth_token');

        return $token;
    }

    private function seeTokenIsRejected(ApiTester $I, string $token): void
    {
        $I->amBearerAuthenticated($token);
        $I->sendGet('auth/current');
        $I->seeResponseCodeIs(HttpCode::UNAUTHORIZED);
    }

    private function findUser3(): User
    {
        return User::findOne(['username' => 'User3']);
    }

    private function setUser3Status(int $status): void
    {
        $user = $this->findUser3();
        $user->status = $status;
        Assert::assertTrue($user->save());
    }
}
