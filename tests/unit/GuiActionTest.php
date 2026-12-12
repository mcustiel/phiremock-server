<?php

use Laminas\Diactoros\ServerRequest;
use Mcustiel\Phiremock\Server\Actions\ActionLocator;
use Mcustiel\Phiremock\Server\Actions\GuiAction;
use Mcustiel\Phiremock\Server\Http\Implementation\FastRouterHandler;
use Mcustiel\Phiremock\Server\Utils\Config\Config;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class GuiActionTest extends TestCase
{
    public function testGuiEndpointRendersHtml(): void
    {
        $locator = $this->getMockBuilder(ActionLocator::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['locate'])
            ->getMock();
        $locator->expects($this->once())
            ->method('locate')
            ->with(ActionLocator::GUI)
            ->willReturn(new GuiAction());

        $router = new FastRouterHandler($locator, $this->createConfig(), new NullLogger());
        $response = $router->dispatch(new ServerRequest([], [], '/__phiremock/gui', 'GET'));
        $body = (string) $response->getBody();
        $resourceHtml = file_get_contents(dirname(__DIR__, 2) . '/resources/gui.html');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('text/html', $response->getHeaderLine('Content-Type'));
        $this->assertNotFalse($resourceHtml);
        $this->assertSame($resourceHtml, $body);
    }

    private function createConfig(): Config
    {
        return new Config([
            Config::IP               => '127.0.0.1',
            Config::PORT             => 8086,
            Config::DEBUG            => true,
            Config::EXPECTATIONS_DIR => sys_get_temp_dir(),
            Config::FACTORY_CLASS    => '',
        ]);
    }
}
