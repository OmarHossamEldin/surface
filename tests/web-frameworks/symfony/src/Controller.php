<?php

namespace App;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

class Controller
{
    public function __construct(private Environment $twig) {}

    public function home(Request $request): Response
    {
        return new Response($this->twig->render('welcome.html.twig', [
            'count' => $request->getSession()->get('count', 0),
        ]));
    }

    public function increment(Request $request): Response
    {
        $session = $request->getSession();
        $session->set('count', $session->get('count', 0) + 1);
        return new RedirectResponse('/');
    }
}
