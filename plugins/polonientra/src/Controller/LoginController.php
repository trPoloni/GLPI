<?php
namespace GlpiPlugin\Polonientra\Controller;

use Glpi\Controller\AbstractController;
use Glpi\Http\Firewall;
use Glpi\Security\Attribute\SecurityStrategy;
use GlpiPlugin\Polonientra\Directory;
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse};
use Symfony\Component\Routing\Attribute\Route;

final class LoginController extends AbstractController
{
    private const BASE = 'https://login.microsoftonline.com/aff099d6-aacb-49e7-9ba5-dd498a1d6fe2/oauth2/v2.0/';
    private const PARAMS = [
        'client_id'=>'0d4bfa7e-38eb-4c6d-86c4-f6f22111e17d',
        'redirect_uri'=>'https://glpi.intranet.trpoloni.com.br/plugins/polonientra/front/callback',
        'scope'=>'https://graph.microsoft.com/User.Read',
    ];
    private const HEADERS = ['Cache-Control'=>'no-store','Referrer-Policy'=>'no-referrer'];

    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    #[Route('front/login', name:'polonientra_start', methods:['GET'])]
    public function start(): Response
    {
        if (\Session::getLoginUserID()) {
            return new RedirectResponse('/');
        }
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(48));
        $_SESSION['polonientra_flow'] = [$state,$verifier,time()+600];
        return new RedirectResponse(self::BASE.'authorize?'.http_build_query(self::PARAMS+[
            'response_type'=>'code','state'=>$state,'code_challenge_method'=>'S256',
            'code_challenge'=>rtrim(strtr(base64_encode(hash('sha256',$verifier,true)),'+/','-_'),'='),
        ]),302,self::HEADERS);
    }

    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    #[Route('front/callback', name:'polonientra_callback', methods:['GET'])]
    public function callback(Request $request): Response
    {
        $failed = new Response('Login Microsoft indisponível. Confirme a importação da conta com a TI e <a href="/">volte ao GLPI</a>.',403,self::HEADERS);
        $flow = $_SESSION['polonientra_flow'] ?? null;
        if (!$flow || \Session::getLoginUserID() || $flow[2]<time()
            || !hash_equals($flow[0],$request->query->getString('state'))) {
            return $failed;
        }
        unset($_SESSION['polonientra_flow']);
        $code = $request->query->getString('code');
        if (!$code || !empty($_SESSION['mfa_success']) || !empty($_SESSION['mfa_exploit_grace_period'])) {
            return $failed;
        }
        try {
            $http = new \GuzzleHttp\Client(['allow_redirects'=>false,'timeout'=>15,'connect_timeout'=>5,'http_errors'=>false]);
            $res = $http->post(self::BASE.'token',['form_params'=>self::PARAMS+[
                'grant_type'=>'authorization_code','code'=>$code,'code_verifier'=>$flow[1],
                'client_secret'=>trim(file_get_contents(GLPI_CONFIG_DIR.'/polonientra.key')),
            ]]);
            if ($res->getStatusCode()!==200) {
                return $failed;
            }
            $token = json_decode((string)$res->getBody(),true,8,JSON_THROW_ON_ERROR)['access_token'] ?? '';
            if (!$token) {
                return $failed;
            }
            $me = $http->get('https://graph.microsoft.com/v1.0/me?$select=id',[
                'headers'=>['Authorization'=>'Bearer '.$token],
            ]);
            $oid = strtolower(json_decode((string)$me->getBody(),true,8,JSON_THROW_ON_ERROR)['id'] ?? '');
            if ($me->getStatusCode()!==200 || !preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/D',$oid)) {
                return $failed;
            }
        } catch (\Throwable $e) {
            return $failed;
        }
        // Delegate MFA, audit logging and session initialization to GLPI.
        $auth = new class extends \Auth {
            public function validateLogin(string $login_name,string $login_password,bool $noauto=false,string $login_auth=''): bool
            {
                $this->setAuthType(self::EXTERNAL);
                $this->extauth = 1;
                $this->user_present = $this->user->getFromDBByCrit(['name'=>$login_name,
                    'authtype'=>self::EXTERNAL,'auths_id'=>Directory::SOURCE,'is_active'=>1,'is_deleted'=>0]);
                return $this->auth_succeded = $this->user_present;
            }
            public function applyValidatedLogin(): bool
            {
                // Never apply directory provisioning rules over local grants.
                return $this->auth_succeded;
            }
        };
        if (!$auth->login($oid,'')) {
            return $failed;
        }
        return new RedirectResponse('/',303,self::HEADERS);
    }
}
