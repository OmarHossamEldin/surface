<?php

namespace App;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent('Editor', template: 'editor.html.twig')]
final class Editor
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public string $draft = '';

    #[LiveAction]
    public function save(RequestStack $requests): RedirectResponse
    {
        $requests->getSession()->set('saved', $this->draft);
        return new RedirectResponse('/');
    }
}
