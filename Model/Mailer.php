<?php declare(strict_types=1);
/**
 * Yireo EmailTester for Magento
 *
 * @author      Yireo (https://www.yireo.com/)
 * @copyright   Copyright 2017 Yireo (https://www.yireo.com/)
 * @license     Open Source License (OSL v3)
 */

namespace Yireo\EmailTester2\Model;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Mail\MessageInterface;
use Magento\Framework\Mail\MimePart;
use Magento\Framework\Mail\Template\FactoryInterface as TemplateFactoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Mail\Template\TransportBuilder;
use Magento\Email\Model\BackendTemplateFactory;
use Magento\Email\Model\ResourceModel\Template as TemplateResourceModel;
use Magento\Framework\Mail\TemplateInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Phrase\RendererInterface;
use Magento\Framework\Translate\Inline\StateInterface;
use Magento\Framework\Validator\EmailAddress as EmailAddressValidator;
use Magento\Email\Model\Template\Config as TemplateConfig;
use Magento\Store\Api\StoreRepositoryInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Exception;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mime\Part\TextPart;
use Yireo\EmailTester2\Behaviour\Errorable;
use Yireo\EmailTester2\Model\Backend\Source\Email as EmailTemplateOptions;
use Yireo\EmailTester2\Model\Mailer\Addressee;
use Yireo\EmailTester2\Model\Mailer\Recipient;

class Mailer extends DataObject
{
    private const SENDER_CONFIG_PATHS = [
        'trans_email/ident_general/email',
        'trans_email/ident_sales/email',
        'trans_email/ident_support/email',
        'trans_email/ident_custom1/email',
        'trans_email/ident_custom2/email',
        'emailtester2/settings/default_sender',
    ];

    /**
     * Include the behaviour of handling errors
     */
    use Errorable;

    /**
     * @var Mailer\AddresseeFactory
     */
    private $addresseeFactory;

    /**
     * @var Mailer\RecipientFactory
     */
    private $recipientFactory;

    /**
     * @var Mailer\VariableBuilder
     */
    private $variableBuilder;

    /**
     * @var  TransportBuilder
     */
    private $transportBuilder;

    /**
     * @var ScopeConfigInterface
     */
    private $scopeConfig;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var StateInterface
     */
    private $inlineTranslation;

    /**
     * @var ManagerInterface
     */
    private $eventManager;

    /**
     * @var TemplateFactoryInterface
     */
    private $templateFactory;

    /**
     * @var TemplateConfig
     */
    private $templateConfig;

    /**
     * @var BackendTemplateFactory
     */
    private $backendTemplateFactory;

    /**
     * @var RendererInterface
     */
    private $renderer;
    /**
     * @var TemplateResourceModel
     */
    private $templateResourceModel;

    /**
     * @var State
     */
    private $appState;

    /**
     * Mailer constructor.
     *
     * @param Mailer\AddresseeFactory $addresseeFactory
     * @param Mailer\RecipientFactory $recipientFactory
     * @param Mailer\VariableBuilder $variableBuilder
     * @param TransportBuilder $transportBuilder
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param StateInterface $inlineTranslation
     * @param ManagerInterface $eventManager
     * @param TemplateFactoryInterface $templateFactory
     * @param BackendTemplateFactory $backendTemplateFactory
     * @param TemplateConfig $templateConfig
     * @param RendererInterface $renderer
     * @param TemplateResourceModel $templateResourceModel
     * @param State $appState
     * @param array $data
     */
    public function __construct(
        Mailer\AddresseeFactory $addresseeFactory,
        Mailer\RecipientFactory $recipientFactory,
        Mailer\VariableBuilder $variableBuilder,
        TransportBuilder $transportBuilder,
        ScopeConfigInterface $scopeConfig,
        StoreManagerInterface $storeManager,
        StateInterface $inlineTranslation,
        ManagerInterface $eventManager,
        TemplateFactoryInterface $templateFactory,
        BackendTemplateFactory $backendTemplateFactory,
        TemplateConfig $templateConfig,
        RendererInterface $renderer,
        TemplateResourceModel $templateResourceModel,
        State $appState,
        private readonly EmailAddressValidator $emailAddressValidator,
        private readonly LoggerInterface $logger,
        private readonly EmailTemplateOptions $emailTemplateOptions,
        private readonly StoreRepositoryInterface $storeRepository,
        array $data = []
    ) {
        parent::__construct($data);
        $this->addresseeFactory = $addresseeFactory;
        $this->recipientFactory = $recipientFactory;
        $this->variableBuilder = $variableBuilder;
        $this->transportBuilder = $transportBuilder;
        $this->scopeConfig = $scopeConfig;
        $this->storeManager = $storeManager;
        $this->inlineTranslation = $inlineTranslation;
        $this->eventManager = $eventManager;
        $this->templateFactory = $templateFactory;
        $this->templateConfig = $templateConfig;
        $this->backendTemplateFactory = $backendTemplateFactory;
        $this->renderer = $renderer;
        $this->templateResourceModel = $templateResourceModel;
        $this->appState = $appState;
    }

    /**
     * @return string
     * @throws LocalizedException
     */
    public function getSubject(): string
    {
        $transport = $this->transportBuilder->getTransport();

        return $this->getMessageSubject($transport->getMessage());
    }

    /**
     * Output the email
     *
     * @return string
     * @throws Exception
     */
    public function getHtml(): string
    {
        $this->prepare();

        return $this->getRawContentFromTransportBuilder();
    }

    /**
     * @return array{body: string, subject: string}
     */
    public function getPreview(): array
    {
        $this->prepare();
        $message = $this->transportBuilder->getTransport()->getMessage();

        return [
            'body' => $this->getRawContentFromMessage($message),
            'subject' => $this->getMessageSubject($message),
        ];
    }

    /**
     * Send the email
     *
     * @return bool
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    public function send(): bool
    {
        $this->prepare();
        $transport = $this->transportBuilder->getTransport();

        try {
            $transport->sendMessage();
            $sent = true;
        } catch (Exception $e) {
            $this->logger->error('Unable to send email: ' . $e->getMessage(), ['exception' => $e]);
            $this->addError('Unable to send email, see var/log/yireo_emailtester2.log for details');
            $sent = false;
        }

        if ($sent === false) {
            $this->processMailerErrors();
        }

        $this->wrapUp();
        return $sent;
    }

    /**
     *
     * @return string
     */
    protected function getRawContentFromTransportBuilder(): string
    {
        return $this->getRawContentFromMessage($this->transportBuilder->getMessage());
    }

    private function getMessageSubject(MessageInterface $message): string
    {
        return (string)$message->getSubject() ?: 'No subject';
    }

    private function getRawContentFromMessage(MessageInterface $message): string
    {
        /** @var string|TextPart|object $body */
        $body = $message->getBody();

        if (is_string($body)) {
            return $body;
        }

        if ($body instanceof TextPart) {
            return $body->getBody();
        }

        if (method_exists($body, 'getRawContent')) {
            return $body->getRawContent();
        }

        $content = '';
        $parts = $body->getParts();
        foreach ($parts as $part) {
            /** @var MimePart $part */
            if (method_exists($part, 'setEncoding')) {
                $part->setEncoding('');
            }

            $content .= $part->getContent();
        }

        return $this->cleanContent($content);
    }

    /**
     * @param string $content
     * @return string
     */
    private function cleanContent(string $content): string
    {
        return quoted_printable_decode($content);
    }

    /**
     *
     */
    private function processMailerErrors()
    {
        if ($this->scopeConfig->getValue('system/smtp/disable', ScopeInterface::SCOPE_STORE)) {
            $this->addError('SMTP is disabled');
        }

        if (!$this->hasErrors()) {
            $this->addError('Check your logs for unknown error');
        }
    }

    /**
     * @return Recipient
     * @throws LocalizedException
     */
    private function getRecipient(): Recipient
    {
        $recipient = $this->recipientFactory->create();

        $email = (string)$this->getData('email');
        if ($email) {
            $this->validateEmailAddress($email);
            $recipient->setEmail($email);
        }

        return $recipient;
    }

    /**
     * @return Addressee
     * @throws LocalizedException
     */
    private function getSender(): Addressee
    {
        $addressee = $this->addresseeFactory->create();

        $sender = (string)$this->getData('sender');
        if ($sender) {
            $this->validateEmailAddress($sender);
            $this->validateSender($sender);
            $addressee->setEmail($sender);
        }

        return $addressee;
    }

    /**
     * @param string $sender
     * @throws LocalizedException
     */
    private function validateSender(string $sender): void
    {
        $allowedSenders = [];
        foreach (self::SENDER_CONFIG_PATHS as $configPath) {
            $allowedSender = (string)$this->scopeConfig->getValue(
                $configPath,
                ScopeInterface::SCOPE_STORE,
                $this->getStoreId()
            );

            if ($allowedSender !== '') {
                $allowedSenders[] = strtolower($allowedSender);
            }
        }

        if (!in_array(strtolower($sender), $allowedSenders, true)) {
            throw new LocalizedException(
                __('Sender "%1" is not one of the email addresses configured for this store', $sender)
            );
        }
    }

    /**
     * @param string $email
     * @throws LocalizedException
     */
    private function validateEmailAddress(string $email): void
    {
        if (!$this->emailAddressValidator->isValid($email)) {
            throw new LocalizedException(__('Invalid email address "%1"', $email));
        }
    }

    /**
     * Prepare for the main action
     *
     * @throws NoSuchEntityException
     * @throws LocalizedException
     */
    private function prepare()
    {
        $this->setDefaultStoreId();
        $this->validateStore();
        $this->validateTemplate();

        $this->inlineTranslation->suspend();
        Phrase::setRenderer($this->renderer);

        $this->prepareTransportBuilder();
    }

    /**
     * @throws LocalizedException
     */
    private function validateStore(): void
    {
        try {
            $this->storeRepository->getById($this->getStoreId());
        } catch (NoSuchEntityException $exception) {
            throw new LocalizedException(__('Store with ID %1 does not exist', $this->getStoreId()));
        }
    }

    /**
     * @throws LocalizedException
     */
    private function validateTemplate(): void
    {
        $template = (string)$this->getData('template');
        foreach ($this->emailTemplateOptions->toOptionArray() as $option) {
            $value = (string)($option['value'] ?? '');
            if ($value !== '' && $value === $template) {
                return;
            }
        }

        throw new LocalizedException(__('Email template "%1" does not exist', $template));
    }

    /**
     * Wrapup the main action
     */
    private function wrapUp()
    {
        $this->inlineTranslation->resume();
    }

    /**
     * Prepare the transport builder
     * @throws LocalizedException
     */
    private function prepareTransportBuilder()
    {
        $template = $this->getTemplate();
        $recipient = $this->getRecipient();

        $templateIdentifier = $template->getId();
        $templateModel = null;
        if ($this->isThemeTemplate()) {
            $templateIdentifier = (string)$this->getData('template');
            $templateModel = ThemeTemplate::class;
        }

        $this->transportBuilder->setTemplateIdentifier($templateIdentifier)
            ->setTemplateModel($templateModel)
            ->setTemplateOptions($this->getTemplateOptions())
            ->setTemplateVars($this->getTemplateVariables())
            ->setFrom($this->getSender()->getAsArray())
            ->addTo($recipient->getEmail(), $recipient->getName());
    }

    /**
     * Check whether the template ID refers to a template of a specific theme (like "template_id/Vendor/theme")
     *
     * @return bool
     */
    private function isThemeTemplate(): bool
    {
        $parts = $this->templateConfig->parseTemplateIdParts((string)$this->getData('template'));

        return !empty($parts['theme']);
    }

    /**
     * @return string
     */
    private function getTemplateId(): string
    {
        $templateId = (string)$this->getData('template');

        if (preg_match('/^([^\/]+)\/(.*)$/', $templateId, $match)) {
            $templateId = (string)$match[1];
        }

        return $templateId;
    }

    /**
     * @return TemplateInterface
     */
    private function getTemplate()
    {
        return $this->loadTemplate($this->getTemplateId());
    }

    /**
     * @return array
     */
    private function getTemplateVariables(): array
    {
        $template = $this->getTemplate();
        $variables = $this->buildVariables($template);
        $variables['subject'] = $template->getSubject();

        if ($this->matchTemplate($template, 'checkout_payment_failed_template')) {
            $variables['customer'] = $variables['customerName'] ?? '';
        }

        $this->dispatchEventEmailOrderSetTemplateVarsBefore($variables);
        $this->dispatchEventEmailShipmentSetTemplateVarsBefore($variables);
        $this->dispatchEventEmailCreditmemoSetTemplateVarsBefore($variables);
        $this->dispatchEventEmailtesterVariables($variables);

        return $variables;
    }

    /**
     * @return array
     */
    private function getTemplateOptions(): array
    {
        $templateId = $this->getTemplateId();
        $area = Area::AREA_FRONTEND;
        if (!preg_match('/^([0-9]+)$/', $templateId)) {
            $area = $this->templateConfig->getTemplateArea($templateId);
        }

        return ['area' => $area, 'store' => $this->getStoreId()];
    }

    /**
     * @param array $variables
     */
    private function dispatchEventEmailOrderSetTemplateVarsBefore(array &$variables)
    {
        $eventTransport = new DataObject($variables);
        $this->eventManager->dispatch(
            'email_order_set_template_vars_before',
            [
                'sender' => $this,
                'transport' => $eventTransport,
                'transportObject' => $eventTransport,
            ]
        );

        $variables = $eventTransport->getData();
    }

    /**
     * @param array $variables
     */
    private function dispatchEventEmailShipmentSetTemplateVarsBefore(array &$variables)
    {
        $transport = new DataObject($variables);
        $this->eventManager->dispatch(
            'email_shipment_set_template_vars_before',
            [
                'sender' => $this,
                'transport' => $variables,
                'transportObject' => $transport
            ]
        );

        $variables = $transport->getData();
    }

    /**
     * @param array $variables
     */
    private function dispatchEventEmailCreditmemoSetTemplateVarsBefore(array &$variables)
    {
        $transport = new DataObject($variables);
        $this->eventManager->dispatch(
            'email_creditmemo_set_template_vars_before',
            [
                'sender' => $this,
                'transport' => $variables,
                'transportObject' => $transport
            ]
        );

        $variables = $transport->getData();
    }

    /**
     * @param array $variables
     */
    private function dispatchEventEmailtesterVariables(array &$variables)
    {
        $this->eventManager->dispatch(
            'emailtester_variables',
            ['variables' => &$variables]
        );
    }

    /**
     * @param mixed $templateId
     *
     * @return TemplateInterface
     */
    private function loadTemplate($templateId): TemplateInterface
    {
        if (preg_match('/^([0-9]+)$/', $templateId)) {
            $template = $this->backendTemplateFactory->create();
            $this->templateResourceModel->load($template, $templateId);
            return $template;
        }

        $template = $this->templateFactory->get($templateId);
        return $template;
    }

    /**
     * @param TemplateInterface $template
     * @param string $name
     *
     * @return bool
     */
    private function matchTemplate(TemplateInterface $template, string $name): bool
    {
        if ($template->getId() === $name) {
            return true;
        }

        if ($template->getOrigTemplateCode() === $name) {
            return true;
        }

        return false;
    }

    /**
     * Make sure a valid store ID is set
     *
     * @throws NoSuchEntityException
     */
    private function setDefaultStoreId()
    {
        $storeId = $this->getStoreId();

        if (!$storeId > 0) {
            $storeId = (int)$this->storeManager->getStore()->getId();
            $this->setStoreId($storeId);
        }
    }

    /**
     * Collect all variables to insert into the email template
     *
     * @param TemplateInterface $template
     * @return array
     */
    private function buildVariables(TemplateInterface $template): array
    {
        $this->appState->emulateAreaCode(
            Area::AREA_FRONTEND,
            function () use ($template) {
                $data = $this->getData();
                $data['template_code'] = $this->getTemplateCode($template);
                $this->variableBuilder->setData($data);
            }
        );

        return $this->variableBuilder->getVariables();
    }

    /**
     * @param TemplateInterface $template
     * @return string
     */
    private function getTemplateCode(TemplateInterface $template): string
    {
        $origTemplateCode = (string)$template->getOrigTemplateCode();
        if ($origTemplateCode !== '') {
            return $origTemplateCode;
        }

        return $this->getTemplateId();
    }

    /**
     * @return int
     */
    private function getStoreId(): int
    {
        return (int)$this->getData('store_id');
    }

    /**
     * @param int $storeId
     */
    private function setStoreId(int $storeId)
    {
        $this->setData('store_id', $storeId);
    }
}
