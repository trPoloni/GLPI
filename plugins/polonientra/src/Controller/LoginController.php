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
    private const HEADERS = ['Cache-Control'=>'no-store','Referrer-Policy'=>'no-referrer'];

    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    #[Route('front/login', name:'polonientra_start', methods:['GET'])]
    public function start(Request $request): Response
    {
        $failed = new Response('<!DOCTYPE html><html lang="pt-BR"><meta charset="utf-8">'.
            '<meta name="viewport" content="width=device-width,initial-scale=1">'.
            '<title>GLPI • Portal Poloni</title><main><h2>Acesso ao GLPI</h2>'.
            '<p>Não foi possível entrar com sua conta Microsoft. Reabra o aplicativo pelo portal. '.
            'Se o problema persistir, solicite à TI a sincronização da conta.</p></main>'.
            '<script src="/plugins/polonientra/js/portal-v2.js"></script></html>',403,self::HEADERS);
        $header = (string)$request->headers->get('X-Poloni-Sso','');
        $file = GLPI_CONFIG_DIR.'/polonientra-portal.key';
        if (!is_readable($file) || !preg_match('/^([a-f0-9-]{36})\.(\d{10})\.(pg_[a-f0-9]{24}_)\.([a-f0-9]{64})$/D',$header,$m)
            || abs(time()-(int)$m[2])>30) {
            return $failed;
        }
        $key = trim(file_get_contents($file));
        $payload = $m[1].'.'.$m[2].'.'.$m[3];
        if (strlen($key)!==64 || !hash_equals(hash_hmac('sha256',$payload,$key),$m[4])) {
            return $failed;
        }
        $oid = $m[1];
        if (\Session::getLoginUserID()) {
            $user = new \User();
            return Directory::resolveUser($user,$oid) && (int)$user->getID()===(int)\Session::getLoginUserID()
                ? new RedirectResponse('/',303,self::HEADERS) : $failed;
        }
        if (!empty($_SESSION['mfa_success']) || !empty($_SESSION['mfa_exploit_grace_period'])) {
            return $failed;
        }
        // Delegate MFA, audit logging and session initialization to GLPI.
        $auth = new class extends \Auth {
            public function validateLogin(string $login_name,string $login_password,bool $noauto=false,string $login_auth=''): bool
            {
                $this->setAuthType(self::EXTERNAL);
                $this->extauth = 1;
                $this->user_present = Directory::resolveUser($this->user,$login_name);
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
