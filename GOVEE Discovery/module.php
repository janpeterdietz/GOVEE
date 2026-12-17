<?php

declare(strict_types=1);

class GOVEEDiscovery extends IPSModule
{
    private const PARENT_DATA_ID = '{244A8DDD-ECFF-489F-6B91-F436AFAE7115}';
    private const COMPATIBLE_PARENT_ID = '{87579ED9-E5BC-EBCD-0095-8D532ECC16BC}';
    private const GOVEE_LIGHT_MODULE_ID = '{E1C6AE31-06E8-74DF-CE5F-6DE9A7AED29D}';
    private const MULTICAST_IP = '239.255.255.250';
    private const MULTICAST_PORT = 4001;
    private const SCAN_INTERVAL_SECONDS = 300;

    public function Create()
    {
        // Never delete this line!
        parent::Create();

        $this->SetBuffer('Devices', '{}');
        $this->RegisterTimer('ScanTimer', 0, 'GVL_ScanDevices(' . $this->InstanceID . ');');
    }

    public function Destroy()
    {
        // Never delete this line!
        parent::Destroy();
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

    public function ApplyChanges()
    {
        // Never delete this line!
        parent::ApplyChanges();

        $this->ScanDevices();
        $this->SetTimerInterval('ScanTimer', self::SCAN_INTERVAL_SECONDS * 1000);

        $this->SetReceiveDataFilter('.*scan.*');
    }

    public function SendData(string $Payload)
    {
        if ($this->HasActiveParent()) {
            $this->SendDataToParent(json_encode([
                'DataID'          => self::PARENT_DATA_ID,
                'Buffer'          => $Payload,
                'ClientIP'        => self::MULTICAST_IP,
                'ClientPort'      => self::MULTICAST_PORT,
                'Broadcast'       => true,
                'EnableBroadcast' => true,
            ]));
        }
    }

    public function ReceiveData($JSONString)
    {
        $data = json_decode($JSONString, true);
        if (!is_array($data) || !isset($data['Buffer'])) {
            return;
        }

        $buffer = json_decode((string)$data['Buffer'], true);
        if (!is_array($buffer) || !isset($buffer['msg']['data']) || !is_array($buffer['msg']['data'])) {
            return;
        }

        $newDevice = $buffer['msg']['data'];
        if (!array_key_exists('device', $newDevice)) {
            return;
        }

        $devices = json_decode($this->GetBuffer('Devices'), true);
        if (!is_array($devices)) {
            $devices = [];
        }

        $devices[$newDevice['device']] = $newDevice;
        $this->SetBuffer('Devices', json_encode($devices));
    }

    public function ScanDevices()
    {
        $this->SetBuffer('Devices', '{}');

        $payload = json_encode([
            'msg' => [
                'cmd'  => 'scan',
                'data' => [
                    'account_topic' => 'reserve',
                ],
            ],
        ]);

        $this->SendData($payload);
    }

    public function GetConfigurationForm()
    {
        $this->ScanDevices();
        IPS_Sleep(1000);

        $newDevices = json_decode($this->GetBuffer('Devices'), true);
        if (!is_array($newDevices)) {
            $newDevices = [];
        }

        $availableDevices = [];
        foreach ($newDevices as $device) {
            if (!is_array($device)) {
                continue;
            }

            $sku = (string)($device['sku'] ?? 'Unknown');
            $deviceId = (string)($device['device'] ?? '');
            $ipAddress = (string)($device['ip'] ?? '');

            $availableDevices[] = [
                'name'       => 'Govee ' . $sku,
                'InstanzID'  => '0',
                'DeviceID'   => $deviceId,
                'IPAddress'  => $ipAddress,
                'create'     => [
                    'moduleID'      => self::GOVEE_LIGHT_MODULE_ID,
                    'configuration' => [
                        'DeviceID'  => $deviceId,
                        'IPAddress' => $ipAddress,
                        'Active'    => true,
                    ],
                ],
            ];
        }

        $newDeviceCount = count($availableDevices);
        $lostDevices = [];

        foreach (IPS_GetInstanceListByModuleID(self::GOVEE_LIGHT_MODULE_ID) as $instanceID) {
            $matchedInstance = false;
            $instDeviceId = IPS_GetProperty($instanceID, 'DeviceID');
            $instIpAddress = IPS_GetProperty($instanceID, 'IPAddress');

            foreach ($availableDevices as $key => $device) {
                $sameDeviceId = ($device['DeviceID'] !== '' && $device['DeviceID'] === $instDeviceId);
                $sameIpFallback = ($device['IPAddress'] === $instIpAddress && $instDeviceId === '');

                if ($sameDeviceId || $sameIpFallback) {
                    $availableDevices[$key]['instanceID'] = $instanceID;
                    $availableDevices[$key]['IPAddress'] = $instIpAddress;
                    $availableDevices[$key]['Active'] = IPS_GetProperty($instanceID, 'Active');
                    $availableDevices[$key]['timerinterval'] = IPS_GetProperty($instanceID, 'Interval');
                    $availableDevices[$key]['name'] = IPS_GetName($instanceID);
                    $matchedInstance = true;
                }
            }

            if (!$matchedInstance) {
                $lostDevices[] = [
                    'instanceID'    => $instanceID,
                    'DeviceID'      => $instDeviceId,
                    'IPAddress'     => $instIpAddress,
                    'Active'        => IPS_GetProperty($instanceID, 'Active'),
                    'timerinterval' => IPS_GetProperty($instanceID, 'Interval'),
                    'name'          => IPS_GetName($instanceID),
                ];
            }
        }

        foreach ($lostDevices as $index => $lostDevice) {
            $availableDevices[$newDeviceCount + $index] = $lostDevice;
        }

        if (count($availableDevices) === 0) {
            $availableDevices[] = [
                'name' => 'no devices found',
            ];
        }

        return json_encode([
            'actions' => [
                [
                    'type'    => 'Configurator',
                    'caption' => 'Govee Konfigurator',
                    'delete'  => true,
                    'columns' => [
                        [
                            'name'    => 'name',
                            'caption' => 'Name',
                            'width'   => 'auto',
                        ],
                        [
                            'name'    => 'DeviceID',
                            'caption' => 'Device Identifier',
                            'width'   => '200px',
                        ],
                        [
                            'name'    => 'IPAddress',
                            'caption' => 'IP Address',
                            'width'   => '150px',
                        ],
                        [
                            'name'    => 'Active',
                            'caption' => 'Active',
                            'width'   => '150px',
                        ],
                        [
                            'name'    => 'timerinterval',
                            'caption' => 'Timer Interval',
                            'width'   => '150px',
                        ],
                    ],
                    'values' => $availableDevices,
                ],
            ],
        ]);
    }
}
