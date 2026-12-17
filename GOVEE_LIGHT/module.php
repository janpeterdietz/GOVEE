<?php

declare(strict_types=1);

class GOVEELight extends IPSModule
{
    private const PARENT_DATA_ID = '{244A8DDD-ECFF-489F-6B91-F436AFAE7115}';
    private const COMPATIBLE_PARENT_ID = '{87579ED9-E5BC-EBCD-0095-8D532ECC16BC}';
    private const GOVEE_PORT = 4003;
    private const REFRESH_DELAY_MS = 800;

    public function Create()
    {
        // Never delete this line!
        parent::Create();

        if (!IPS_VariableProfileExists('GVL.ColorTemperature')) {
            IPS_CreateVariableProfile('GVL.ColorTemperature', VARIABLETYPE_INTEGER);
            IPS_SetVariableProfileText('GVL.ColorTemperature', '', ' K');
            IPS_SetVariableProfileValues('GVL.ColorTemperature', 0, 4300, 1);
        }

        $this->RegisterPropertyBoolean('Active', false);
        $this->RegisterPropertyInteger('Interval', 10);
        $this->RegisterPropertyString('DeviceID', '');
        $this->RegisterPropertyString('IPAddress', '192.168.178.1');

        $this->RegisterVariableBoolean('State', $this->Translate('State'), '~Switch', 10);
        $this->RegisterVariableInteger('Brightness', $this->Translate('Brightness'), '~Intensity.100', 20);
        $this->RegisterVariableInteger('Color', $this->Translate('Color'), '~HexColor', 30);
        $this->RegisterVariableInteger('ColorTemperature', $this->Translate('Color Temperature'), 'GVL.ColorTemperature', 40);
        $this->RegisterVariableBoolean('Reachable', $this->Translate('Reachable'), '', 50);

        $this->RegisterAttributeInteger('Reachable_Counter', 0);
        $this->SetValue('Reachable', false);

        $this->EnableAction('State');
        $this->EnableAction('Brightness');
        $this->EnableAction('Color');
        $this->EnableAction('ColorTemperature');

        $this->RegisterTimer(
            'Updatestate',
            $this->ReadPropertyInteger('Interval') * 1000,
            'GVL_UpdateState(' . $this->InstanceID . ');'
        );
    }

    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'      => 'connect',
            'moduleIDs' => [
                self::COMPATIBLE_PARENT_ID,
            ],
        ]);
    }

    public function Destroy()
    {
        // Never delete this line!
        parent::Destroy();
    }

    public function ApplyChanges()
    {
        // Never delete this line!
        parent::ApplyChanges();

        if ($this->ReadPropertyBoolean('Active')) {
            $this->SetTimerInterval('Updatestate', $this->ReadPropertyInteger('Interval') * 1000);
            $this->SetStatus(102);
        } else {
            $this->SetTimerInterval('Updatestate', 0);
            $this->SetStatus(104);
        }

        $ipAddress = $this->ReadPropertyString('IPAddress');
        $this->SetSummary($ipAddress);

        $filter = '.*cmd.*'
            . '.*devStatus.*'
            . '.*"ClientIP":.*'
            . '.*"' . preg_quote($ipAddress, '/') . '".*';

        $this->SetReceiveDataFilter($filter);
    }

    public function SendData(string $Payload)
    {
        $counter = $this->ReadAttributeInteger('Reachable_Counter');
        if ($counter > 10) {
            $counter = 2;
        }
        $this->WriteAttributeInteger('Reachable_Counter', $counter + 1);

        if ($counter > 1) {
            $this->SetValue('Reachable', false);
        }

        if ($this->HasActiveParent()) {
            $this->SendDataToParent(json_encode([
                'DataID'          => self::PARENT_DATA_ID,
                'Buffer'          => $Payload,
                'ClientIP'        => $this->ReadPropertyString('IPAddress'),
                'ClientPort'      => self::GOVEE_PORT,
                'Broadcast'       => false,
                'EnableBroadcast' => false,
            ]));
        }
    }

    public function ReceiveData($JSONString)
    {
        $data = json_decode($JSONString);
        if (!is_object($data) || !isset($data->ClientIP, $data->Buffer)) {
            return;
        }

        if ($data->ClientIP !== $this->ReadPropertyString('IPAddress')) {
            return;
        }

        $buffer = json_decode((string)$data->Buffer, true);
        if (!is_array($buffer) || !isset($buffer['msg']['cmd'], $buffer['msg']['data'])) {
            return;
        }

        if ($buffer['msg']['cmd'] !== 'devStatus') {
            return;
        }

        $this->WriteAttributeInteger('Reachable_Counter', 0);
        $this->SetValue('Reachable', true);

        $deviceData = $buffer['msg']['data'];

        if (isset($deviceData['onOff'])) {
            $this->SetValue('State', (bool)$deviceData['onOff']);
        }

        if (isset($deviceData['brightness'])) {
            $this->SetValue('Brightness', (int)$deviceData['brightness']);
        }

        if (isset($deviceData['color']['r'], $deviceData['color']['g'], $deviceData['color']['b'])) {
            $r = (int)$deviceData['color']['r'];
            $g = (int)$deviceData['color']['g'];
            $b = (int)$deviceData['color']['b'];
            $color = ($r * 256 * 256) + ($g * 256) + $b;
            $this->SetValue('Color', $color);
        }

        if (isset($deviceData['colorTemInKelvin'])) {
            $this->SetValue('ColorTemperature', (int)$deviceData['colorTemInKelvin']);
        }
    }

    public function RequestAction($Ident, $Value)
    {
        switch ($Ident) {
            case 'State':
                $this->setState((bool)$Value);
                break;
            case 'Brightness':
                $this->setBrightness((int)$Value);
                break;
            case 'Color':
                $this->setColor((int)$Value);
                break;
            case 'ColorTemperature':
                $this->setColorTemperature((int)$Value);
                break;
            default:
                $this->SendDebug(__FUNCTION__, 'Invalid Action: ' . $Ident, 0);
                break;
        }
    }

    public function UpdateState()
    {
        $this->SetTimerInterval('Updatestate', 0);

        $payload = json_encode([
            'msg' => [
                'cmd'  => 'devStatus',
                'data' => new stdClass(),
            ],
        ]);
        $this->SendData($payload);

        $this->SetTimerInterval('Updatestate', $this->ReadPropertyInteger('Interval') * 1000);
    }

    private function setState(bool $state)
    {
        $payload = json_encode([
            'msg' => [
                'cmd'  => 'turn',
                'data' => [
                    'value' => (int)$state,
                ],
            ],
        ]);

        $this->sendCommandAndScheduleRefresh($payload);
    }

    private function setBrightness(int $brightness)
    {
        $value = max(0, min(100, $brightness));
        $payload = json_encode([
            'msg' => [
                'cmd'  => 'brightness',
                'data' => [
                    'value' => $value,
                ],
            ],
        ]);

        $this->sendCommandAndScheduleRefresh($payload);
    }

    private function setColor(int $color)
    {
        $r = (int)($color / 256 / 256);
        $g = (int)(($color - ($r * 256 * 256)) / 256);
        $b = (int)($color - ($r * 256 * 256) - ($g * 256));

        $payload = json_encode([
            'msg' => [
                'cmd'  => 'colorwc',
                'data' => [
                    'color' => [
                        'r' => $r,
                        'g' => $g,
                        'b' => $b,
                    ],
                    'colorTemInKelvin' => 0,
                ],
            ],
        ]);

        $this->sendCommandAndScheduleRefresh($payload);
    }

    private function setColorTemperature(int $colorTemperature)
    {
        $payload = json_encode([
            'msg' => [
                'cmd'  => 'colorwc',
                'data' => [
                    'color' => [
                        'r' => 0,
                        'g' => 0,
                        'b' => 0,
                    ],
                    'colorTemInKelvin' => $colorTemperature,
                ],
            ],
        ]);

        $this->sendCommandAndScheduleRefresh($payload);
    }

    private function sendCommandAndScheduleRefresh(string $payload)
    {
        $this->SendData($payload);
        $this->SetTimerInterval('Updatestate', self::REFRESH_DELAY_MS);
    }
}
