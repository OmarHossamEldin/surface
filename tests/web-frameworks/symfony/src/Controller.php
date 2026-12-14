<?php

namespace App;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class Controller
{
    public function __construct(private Environment $twig, private CsrfTokenManagerInterface $csrf) {}

    private function verify(Request $request): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken('fixture', $request->request->get('_token')))) {
            throw new AccessDeniedHttpException();
        }
    }

    public function login(Request $request): Response
    {
        $this->verify($request);
        if ($request->request->get('pin') !== '1234') {
            throw new AccessDeniedHttpException();
        }
        $request->getSession()->migrate(true);
        $request->getSession()->set('user', 'Alice');
        return new RedirectResponse('/');
    }

    public function upload(Request $request): Response
    {
        $this->verify($request);
        $file = $request->files->get('document');
        if (!$file || !$file->isValid()) {
            return new Response('Upload failed', 422);
        }
        return new Response(hash_file('sha256', $file->getPathname()));
    }

    public function export(Request $request): Response
    {
        $this->requireLogin($request);
        return new Response("user,count\n".$request->getSession()->get('user').','.$request->getSession()->get('count')."\n",
            200, ['Content-Type' => 'text/csv', 'Content-Disposition' => 'attachment; filename="symfony.csv"']);
    }

    public function report(Request $request): Response
    {
        $this->requireLogin($request);
        require_once dirname(__DIR__).'/report.php';
        return new Response(fixturePdf((int) $request->getSession()->get('count')), 200,
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="symfony.pdf"']);
    }

    private function requireLogin(Request $request): void
    {
        if ($request->getSession()->get('user') !== 'Alice') {
            throw new AccessDeniedHttpException();
        }
    }

    public function home(Request $request): Response
    {
        return new Response($this->twig->render('welcome.html.twig', [
            'count' => $request->getSession()->get('count', 0),
        ]));
    }

    public function increment(Request $request): Response
    {
        $this->verify($request);
        $session = $request->getSession();
        $session->set('count', $session->get('count', 0) + 1);
        return new RedirectResponse('/');
    }
}
