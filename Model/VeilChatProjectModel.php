<?php

namespace Kanboard\Plugin\Veil\Model;

use Kanboard\Plugin\AgentChat\Model\ProjectModelWithChatFiles;

/** Used only when AgentChat's project model is in place, so its chat-image clean-up is kept. */
class VeilChatProjectModel extends ProjectModelWithChatFiles
{
    use HidesProjectIds;
}
