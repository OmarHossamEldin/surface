<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new \Symfony\UX\StimulusBundle\StimulusBundle();
        yield new \Symfony\UX\TwigComponent\TwigComponentBundle();
        yield new \Symfony\UX\LiveComponent\LiveComponentBundle();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'surface-symfony-test-only',
            'csrf_protection' => true,
            'session' => ['enabled' => true, 'cookie_lifetime' => 7200, 'save_path' => '%kernel.project_dir%/var/sessions'],
        ]);
        $container->extension('twig', ['default_path' => '%kernel.project_dir%/templates']);
        $container->extension('twig_component', [
            'defaults' => ['App\\' => ['template_directory' => '']],
            'anonymous_template_directory' => 'components',
        ]);
        $container->services()->set(Controller::class)->autowire()->public();
        $container->services()->set(Editor::class)->autowire()->autoconfigure();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('home', '/')->controller([Controller::class, 'home'])->methods(['GET']);
        $routes->add('increment', '/increment')->controller([Controller::class, 'increment'])->methods(['POST']);
        $routes->import('../vendor/symfony/ux-live-component/config/routes.php')->prefix('/components');
        foreach (['login', 'upload', 'export', 'report'] as $action) {
            $routes->add($action, '/'.$action)->controller([Controller::class, $action])
                ->methods([in_array($action, ['export', 'report'], true) ? 'GET' : 'POST']);
        }
    }
}
