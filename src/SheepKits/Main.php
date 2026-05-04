<?php
declare(strict_types=1);

namespace SheepKits;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\item\StringToItemParser;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use Vecnavium\FormsUI\SimpleForm;

final class Main extends PluginBase{

    private Config $cooldowns;

    protected function onEnable() : void{
        @mkdir($this->getDataFolder());
        $this->saveDefaultConfig();
        $this->cooldowns = new Config($this->getDataFolder() . "cooldowns.yml", Config::YAML, [
            "players" => []
        ]);
    }

    protected function onDisable() : void{
        $this->cooldowns->save();
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(strtolower($command->getName()) !== "kits"){
            return false;
        }

        if(!$sender instanceof Player){
            $sender->sendMessage("§cCommande uniquement en jeu.");
            return true;
        }

        $this->openKitsForm($sender);
        return true;
    }

    private function openKitsForm(Player $player) : void{
        $kits = $this->getConfig()->get("kits", []);

        $form = new SimpleForm(function(Player $player, $data) use ($kits) : void{
            if($data === null){
                return;
            }

            if(!isset($kits[$data]) || !is_array($kits[$data])){
                $player->sendMessage("§cKit introuvable.");
                return;
            }

            $kitName = (string) $data;
            $kitData = $kits[$kitName];
            $this->claimKit($player, $kitName, $kitData);
        });

        $form->setTitle((string) $this->getConfig()->get("form-title", "§6SheepKits"));
        $form->setContent((string) $this->getConfig()->get("form-content", "§fChoisis un kit :"));

        foreach($kits as $kitName => $kitData){
            if(!is_array($kitData)){
                continue;
            }

            $permission = trim((string) ($kitData["permission"] ?? ""));
            $hasPermission = $permission === "" ? true : $player->hasPermission($permission);
            $status = $hasPermission ? "§a✔ Autorisé" : "§c✘ Refusé";

            $cooldown = (int) ($kitData["cooldown"] ?? -1);
            $cooldownText = $cooldown === -1 ? "§7Cooldown: §aAucun" : "§7Cooldown: §e{$cooldown}s";

            $form->addButton("§6{$kitName}\n{$status}\n{$cooldownText}", -1, "", (string) $kitName);
        }

        $player->sendForm($form);
    }

    private function claimKit(Player $player, string $kitName, array $kitData) : void{
        $permission = trim((string) ($kitData["permission"] ?? ""));
        if($permission !== "" && !$player->hasPermission($permission)){
            $player->sendMessage("§cTu n'as pas la permission pour ce kit (§7{$permission}§c).");
            return;
        }

        $cooldown = (int) ($kitData["cooldown"] ?? -1);
        $playerKey = strtolower($player->getName());
        $lastUse = (int) $this->cooldowns->getNested("players.{$playerKey}.{$kitName}", 0);

        if($cooldown !== -1 && $lastUse > 0){
            $remaining = ($lastUse + $cooldown) - time();
            if($remaining > 0){
                $player->sendMessage("§cTu dois attendre encore §e" . $this->formatTime($remaining) . "§c avant de reprendre ce kit.");
                return;
            }
        }

        $items = $kitData["items"] ?? [];
        if(!is_array($items) || count($items) === 0){
            $player->sendMessage("§cCe kit ne contient aucun item.");
            return;
        }

        $parser = StringToItemParser::getInstance();
        foreach($items as $itemLine){
            if(!is_string($itemLine)){
                continue;
            }

            $parts = explode(":", $itemLine);
            $identifier = trim((string) ($parts[0] ?? ""));
            $count = max(1, (int) ($parts[1] ?? 1));

            if($identifier === ""){
                continue;
            }

            $item = $parser->parse($identifier);
            if($item === null){
                $this->getLogger()->warning("Item invalide dans le kit '{$kitName}': {$identifier}");
                continue;
            }

            $item->setCount($count);
            $player->getInventory()->addItem($item);
        }

        if($cooldown !== -1){
            $this->cooldowns->setNested("players.{$playerKey}.{$kitName}", time());
            $this->cooldowns->save();
        }

        $player->sendMessage("§aTu as reçu le kit §6{$kitName}§a.");
    }

    private function formatTime(int $seconds) : string{
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $secs = $seconds % 60;

        $parts = [];
        if($hours > 0){
            $parts[] = $hours . "h";
        }
        if($minutes > 0){
            $parts[] = $minutes . "m";
        }
        if($secs > 0 || count($parts) === 0){
            $parts[] = $secs . "s";
        }

        return implode(" ", $parts);
    }
}
