<?php

declare(strict_types=1);

class GOVEESplitter extends IPSModule
{
    private const UDP_SOCKET_MODULE_ID = '{82347F20-F541-41E1-AC5B-A636FD3AE2D8}';
    private const PARENT_DATA_ID = '{8E4D9B23-E0F2-1E05-41D8-C21EA53B8706}';
    private const CHILD_DATA_ID = '{D8E76447-9EC7-BCE8-8DE2-473BB8EC6379}';

    public function Create()
    {
        // Never delete this line!
        parent::Create();

        $this->ConnectParent(self::UDP_SOCKET_MODULE_ID);
    }

    public function GetCompatibleParents(): string
    {
        return json_encode([
            'type'      => 'connect',
            'moduleIDs' => [
                self::UDP_SOCKET_MODULE_ID,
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

        $config = json_decode($this->GetConfigurationForParent(), true);
        if (is_array($config) && isset($config['BindIP'], $config['BindPort'])) {
            $this->SetSummary('UDP Config: ' . $config['BindIP'] . ':' . $config['BindPort']);
        }

        $this->SetStatus(102);
    }

    public function GetConfigurationForParent()
    {
        $settings = [
            'BindPort'           => 4002,
            'BindIP'             => '0.0.0.0',
            'EnableBroadcast'    => true,
            'EnableReuseAddress' => true,
            'Host'               => '',
            'Port'               => 4001,
            'Open'               => true,
        ];

        return json_encode($settings, JSON_UNESCAPED_SLASHES);
    }

    public function ForwardData($JSONString)
    {
        $data = json_decode($JSONString);
        if (!is_object($data)) {
            return 'String data for device instance!';
        }

        $this->SendDataToParent(json_encode([
            'DataID'          => self::PARENT_DATA_ID,
            'Buffer'          => $data->Buffer ?? '',
            'ClientIP'        => $data->ClientIP ?? '',
            'ClientPort'      => $data->ClientPort ?? 4003,
            'EnableBroadcast' => true,
            'Broadcast'       => $data->Broadcast ?? false,
        ]));

        return 'String data for device instance!';
    }

    public function ReceiveData($JSONString)
    {
        $data = json_decode($JSONString);
        if (!is_object($data)) {
            return;
        }

        $this->SendDataToChildren(json_encode([
            'DataID'     => self::CHILD_DATA_ID,
            'Buffer'     => $data->Buffer ?? '',
            'ClientIP'   => $data->ClientIP ?? '',
            'ClientPort' => $data->ClientPort ?? 0,
        ]));
    }
}
