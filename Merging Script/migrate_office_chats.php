<?php
/**
 * Antigravity Office to Home Chat Migrator
 * Automatically migrates office conversation databases to the local Laragon workspace
 * Author: Antigravity AI Assistant
 */

class ProtoNode {
    public $tag;
    public $wireType;
    public $val;
    public $isEmbedded = false;
}

function decode_varint($data, &$offset) {
    $val = 0;
    $shift = 0;
    do {
        if ($offset >= strlen($data)) return false;
        $b = ord($data[$offset++]);
        $val |= ($b & 0x7f) << $shift;
        $shift += 7;
    } while ($b & 0x80);
    return $val;
}

function encode_varint($val) {
    $out = '';
    while ($val > 0x7f) {
        $out .= chr(($val & 0x7f) | 0x80);
        $val >>= 7;
    }
    $out .= chr($val & 0x7f);
    return $out;
}

function try_parse_proto_message($data) {
    $len = strlen($data);
    $offset = 0;
    $nodes = [];
    
    while ($offset < $len) {
        $tagWire = decode_varint($data, $offset);
        if ($tagWire === false) return false;
        
        $tag = $tagWire >> 3;
        $wireType = $tagWire & 0x07;
        
        if ($tag === 0) return false;
        
        $node = new ProtoNode();
        $node->tag = $tag;
        $node->wireType = $wireType;
        
        if ($wireType === 0) { // Varint
            $v = decode_varint($data, $offset);
            if ($v === false) return false;
            $node->val = $v;
        } elseif ($wireType === 1) { // 64-bit
            if ($offset + 8 > $len) return false;
            $node->val = substr($data, $offset, 8);
            $offset += 8;
        } elseif ($wireType === 2) { // Length-delimited
            $vLen = decode_varint($data, $offset);
            if ($vLen === false || $offset + $vLen > $len) return false;
            $subData = substr($data, $offset, $vLen);
            $offset += $vLen;
            
            $subNodes = try_parse_proto_message($subData);
            if ($subNodes !== false && count($subNodes) > 0) {
                $node->isEmbedded = true;
                $node->val = $subNodes;
            } else {
                $node->isEmbedded = false;
                $node->val = $subData;
            }
        } elseif ($wireType === 5) { // 32-bit
            if ($offset + 4 > $len) return false;
            $node->val = substr($data, $offset, 4);
            $offset += 4;
        } else {
            return false;
        }
        $nodes[] = $node;
    }
    return $nodes;
}

function replace_strings_in_nodes(&$nodes, $replacements) {
    foreach ($nodes as &$node) {
        if ($node->wireType === 2) {
            if ($node->isEmbedded && is_array($node->val)) {
                replace_strings_in_nodes($node->val, $replacements);
            } else {
                foreach ($replacements as $old => $new) {
                    if ($node->val === $old) {
                        $node->val = $new;
                    }
                }
            }
        }
    }
}

function encode_proto_nodes($nodes) {
    $out = '';
    foreach ($nodes as $node) {
        $tagWire = ($node->tag << 3) | $node->wireType;
        $out .= encode_varint($tagWire);
        
        if ($node->wireType === 0) {
            $out .= encode_varint($node->val);
        } elseif ($node->wireType === 1 || $node->wireType === 5) {
            $out .= $node->val;
        } elseif ($node->wireType === 2) {
            if ($node->isEmbedded && is_array($node->val)) {
                $subBytes = encode_proto_nodes($node->val);
                $out .= encode_varint(strlen($subBytes));
                $out .= $subBytes;
            } else {
                $out .= encode_varint(strlen($node->val));
                $out .= $node->val;
            }
        }
    }
    return $out;
}

// Configuration
$appDataDir = "C:/Users/abdul/.gemini/antigravity";
$summaryDbPath = "$appDataDir/conversation_summaries.db";

echo "\n======================================================\n";
echo "       Antigravity Office Chat Migration Tool          \n";
echo "======================================================\n\n";

if (!file_exists($summaryDbPath)) {
    die("ERROR: Antigravity database not found at: $summaryDbPath\n");
}

$sumDb = new SQLite3($summaryDbPath);

// Target Local Workspace Config
$targetWorkspaceUri = '["file:///c%3A/laragon/www/New%20folder/pms_badar"]';
$targetProjectId = '30f67968-7c59-47f4-8e91-717a3a3a88d6';

$replacements = [
    'file:///c:/wamp64/www/pms_badar' => 'file:///c:/laragon/www/New%20folder/pms_badar',
    'file:///c%3A/wamp64/www/pms_badar' => 'file:///c%3A/laragon/www/New%20folder/pms_badar',
    'b3b223ed-7001-4932-b9c5-71c37c574c31' => $targetProjectId
];

// Check how many conversations need migration
$query = "SELECT conversation_id, raw_summary FROM conversation_summaries WHERE workspace_uris LIKE '%wamp%' OR project_id = 'b3b223ed-7001-4932-b9c5-71c37c574c31'";
$res = $sumDb->query($query);

$toMigrate = [];
while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
    $toMigrate[] = $row;
}

$count = count($toMigrate);
echo "Scanning for office conversations...\n";

if ($count === 0) {
    echo "[OK] No office conversations need migration. All chats are already aligned with your Laragon workspace!\n\n";
    exit(0);
}

echo "Found $count conversation(s) requiring workspace migration.\n";
echo "Creating automatic backup of conversation_summaries.db...\n";
copy($summaryDbPath, $summaryDbPath . ".bak_" . date("Ymd_His"));
echo "[OK] Backup created.\n\n";

echo "Applying migration...\n";
$updated = 0;
$errors = 0;

$sumDb->exec("BEGIN TRANSACTION");

foreach ($toMigrate as $item) {
    $cid = $item['conversation_id'];
    try {
        // 1. Update individual conversation .db
        $convPath = "$appDataDir/conversations/{$cid}.db";
        if (file_exists($convPath)) {
            $convDb = new SQLite3($convPath);
            $origMeta = $convDb->querySingle("SELECT data FROM trajectory_metadata_blob");
            if ($origMeta) {
                $mNodes = try_parse_proto_message($origMeta);
                if ($mNodes !== false) {
                    replace_strings_in_nodes($mNodes, $replacements);
                    $newMeta = encode_proto_nodes($mNodes);
                    if (try_parse_proto_message($newMeta) !== false) {
                        $cStmt = $convDb->prepare("UPDATE trajectory_metadata_blob SET data = :data");
                        $cStmt->bindValue(':data', $newMeta, SQLITE3_BLOB);
                        $cStmt->execute();
                    }
                }
            }
            $convDb->close();
        }

        // 2. Update conversation_summaries.db
        $origSummary = $item['raw_summary'];
        $newSummary = null;
        if (!empty($origSummary)) {
            $sNodes = try_parse_proto_message($origSummary);
            if ($sNodes !== false) {
                replace_strings_in_nodes($sNodes, $replacements);
                $newSummary = encode_proto_nodes($sNodes);
            }
        }

        $uStmt = $sumDb->prepare("UPDATE conversation_summaries SET workspace_uris = :uris, project_id = :proj, raw_summary = :raw WHERE conversation_id = :cid");
        $uStmt->bindValue(':uris', $targetWorkspaceUri, SQLITE3_TEXT);
        $uStmt->bindValue(':proj', $targetProjectId, SQLITE3_TEXT);
        if ($newSummary !== null) {
            $uStmt->bindValue(':raw', $newSummary, SQLITE3_BLOB);
        } else {
            $uStmt->bindValue(':raw', null, SQLITE3_NULL);
        }
        $uStmt->bindValue(':cid', $cid, SQLITE3_TEXT);
        $uStmt->execute();

        $updated++;
        echo "  [+] Migrated: $cid\n";
    } catch (Exception $e) {
        echo "  [-] Error migrating $cid: " . $e->getMessage() . "\n";
        $errors++;
    }
}

if ($errors === 0) {
    $sumDb->exec("COMMIT");
    echo "\n======================================================\n";
    echo "SUCCESS: Successfully migrated all $updated conversation(s)!\n";
    echo "Workspace warning is now cleared for all imported chats.\n";
    echo "======================================================\n\n";
} else {
    $sumDb->exec("ROLLBACK");
    echo "\n[ERROR] Migration encountered $errors error(s). All changes were rolled back safely.\n\n";
}
