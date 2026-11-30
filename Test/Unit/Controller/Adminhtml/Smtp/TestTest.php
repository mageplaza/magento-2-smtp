<?php
/**
 * Mageplaza
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Mageplaza.com license that is
 * available through the world-wide-web at this URL:
 * https://www.mageplaza.com/LICENSE.txt
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade this extension to newer
 * version in the future.
 *
 * @category    Mageplaza
 * @package     Mageplaza_Smtp
 * @copyright   Copyright (c) Mageplaza (https://www.mageplaza.com/)
 * @license     https://www.mageplaza.com/LICENSE.txt
 */
declare(strict_types=1);

namespace Mageplaza\Smtp\Test\Unit\Controller\Adminhtml\Smtp;

use Magento\Email\Model\Template\SenderResolver;
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Framework\Mail\TransportInterface;
use Mageplaza\Smtp\Controller\Adminhtml\Smtp\Test;
use Mageplaza\Smtp\Helper\Data;
use Mageplaza\Smtp\Mail\Rse\Mail;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

#[CoversClass(Test::class)]
#[AllowMockObjectsWithoutExpectations]
class TestTest extends TestCase
{
    private const SAVED = ['host' => 'smtp.saved.com', 'port' => '587', 'username' => 'saved@example.com'];

    private Data&MockObject $helper;

    private Mail&MockObject $mail;

    private function buildController(array $params): Test
    {
        $this->helper = $this->getMockBuilder(Data::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getSmtpConfigByRequestScope', 'getPassword', 'getScopeId'])
            ->getMock();
        $this->helper->method('getSmtpConfigByRequestScope')
            ->willReturnCallback(static fn ($code) => self::SAVED[$code] ?? null);
        $this->helper->method('getPassword')->willReturn('saved-secret');
        $this->helper->method('getScopeId')->willReturn(1);

        $this->mail = $this->createMock(Mail::class);

        $transport = $this->createMock(TransportInterface::class);
        $builder   = $this->createMock(TransportBuilder::class);
        foreach (['setTemplateIdentifier', 'setTemplateOptions', 'setTemplateVars', 'setFrom', 'addTo'] as $method) {
            $builder->method($method)->willReturnSelf();
        }
        $builder->method('getTransport')->willReturn($transport);

        $senderResolver = $this->createMock(SenderResolver::class);
        $senderResolver->method('resolve')->willReturn(['email' => 'a@b.c', 'name' => 'n']);

        $request = $this->createMock(Request::class);
        $request->method('getParams')->willReturn($params);

        $response = $this->createMock(Response::class);
        $response->method('representJson')->willReturnSelf();

        $controller = $this->getMockBuilder(Test::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getRequest', 'getResponse'])
            ->getMock();
        $controller->method('getRequest')->willReturn($request);
        $controller->method('getResponse')->willReturn($response);

        foreach ([
            'smtpDataHelper'    => $this->helper,
            'mailResource'      => $this->mail,
            '_transportBuilder' => $builder,
            'senderResolver'    => $senderResolver,
            'logger'            => $this->createMock(LoggerInterface::class),
        ] as $property => $value) {
            (new ReflectionProperty(Test::class, $property))->setValue($controller, $value);
        }

        return $controller;
    }

    private function params(array $override): array
    {
        return array_merge([
            'to'             => 'to@example.com',
            'from'           => 'general',
            'host'           => self::SAVED['host'],
            'port'           => self::SAVED['port'],
            'username'       => self::SAVED['username'],
            'authentication' => 'login',
            'protocol'       => 'tls',
            'password'       => '******',
            'returnpath'     => '',
            'store'          => 1,
        ], $override);
    }

    public static function changedServerProvider(): array
    {
        return [
            'host'     => [['host' => 'attacker.example']],
            'port'     => [['port' => '2525']],
            'username' => [['username' => 'other@example.com']],
        ];
    }

    #[DataProvider('changedServerProvider')]
    public function testSavedPasswordIsNotSentToUnsavedServer(array $override): void
    {
        $controller = $this->buildController($this->params($override));
        $this->mail->expects($this->never())->method('setSmtpOptions');
        $this->helper->expects($this->never())->method('getPassword');

        $controller->execute();
    }

    public function testSavedPasswordIsUsedForSavedServer(): void
    {
        $controller = $this->buildController($this->params(['host' => ' SMTP.saved.com ']));
        $this->mail->expects($this->once())->method('setSmtpOptions')
            ->with(1, $this->callback(static fn (array $config) => $config['password'] === 'saved-secret'));

        $controller->execute();
    }

    public function testTypedPasswordIsUsedForAnyServer(): void
    {
        $controller = $this->buildController($this->params(['host' => 'new.example', 'password' => 'typed']));
        $this->mail->expects($this->once())->method('setSmtpOptions')
            ->with(1, $this->callback(static fn (array $config) => $config['password'] === 'typed'));

        $controller->execute();
    }
}
