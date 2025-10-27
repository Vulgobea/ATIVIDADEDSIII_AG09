<?php
declare(strict_types=1);
session_start();

// Configuração
date_default_timezone_set('America/Sao_Paulo');

// Incluir classes
require_once 'Database.php';
require_once 'AlgoritmoSRS.php';
require_once 'MaterialEstudo.php';
require_once 'Cartao.php';
require_once 'CartaoRepository.php';
require_once 'BaralhoRepository.php';

// Inicializar repositórios
$cartaoRepo = new CartaoRepository();
$baralhoRepo = new BaralhoRepository();
$algoritmo = new AlgoritmoSRS();

// Simular usuário logado (em produção, viria do sistema de login)
$perfilCodigo = 1; // ID do perfil do usuário

// Processar ações AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'responder':
                try {
                    $cartaoId = (int) $_POST['cartao_id'];
                    $acertou = $_POST['acertou'] === 'true';
                    
                    // Buscar cartão do banco
                    $cartao = $cartaoRepo->buscarPorId($cartaoId);
                    
                    if ($cartao) {
                        $nivelAnterior = $cartao->getNivelAprendizagem();
                        
                        // Processar resposta usando o algoritmo SRS
                        $cartao->responder($acertou, $algoritmo);
                        
                        // Atualizar no banco
                        $cartaoRepo->atualizar($cartaoId, $cartao, $acertou);
                        
                        // Registrar no histórico
                        $cartaoRepo->registrarHistorico(
                            $cartaoId, 
                            $acertou, 
                            $nivelAnterior, 
                            $cartao->getNivelAprendizagem()
                        );
                        
                        echo json_encode([
                            'success' => true,
                            'message' => $acertou ? '✅ Ótimo! Continue assim!' : '📚 Vamos revisar em breve!',
                            'proximaRevisao' => $cartao->getDataProximaRevisao()->format('d/m/Y'),
                            'novoNivel' => $cartao->getNivelAprendizagem()
                        ]);
                    } else {
                        echo json_encode(['success' => false, 'message' => 'Cartão não encontrado']);
                    }
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'message' => 'Erro: ' . $e->getMessage()]);
                }
                exit;
                
            case 'adicionar_cartao':
                try {
                    $metodoEstudoId = (int) $_POST['baralho_id'];
                    $pergunta = trim($_POST['pergunta']);
                    $resposta = trim($_POST['resposta']);
                    
                    if (!empty($pergunta) && !empty($resposta)) {
                        $novoCartao = new Cartao($pergunta, $resposta);
                        $cartaoId = $cartaoRepo->inserir($novoCartao, $metodoEstudoId);
                        
                        echo json_encode([
                            'success' => true,
                            'message' => '✅ Cartão adicionado com sucesso!',
                            'cartaoId' => $cartaoId
                        ]);
                    } else {
                        echo json_encode([
                            'success' => false,
                            'message' => '⚠️ Preencha todos os campos!'
                        ]);
                    }
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'message' => 'Erro: ' . $e->getMessage()]);
                }
                exit;
                
            case 'criar_baralho':
                try {
                    $materia = trim($_POST['materia']);
                    $descricao = trim($_POST['descricao'] ?? '');
                    
                    if (!empty($materia)) {
                        $baralhoId = $baralhoRepo->inserir($materia, $descricao, $perfilCodigo);
                        
                        echo json_encode([
                            'success' => true,
                            'message' => '✅ Baralho criado com sucesso!',
                            'baralhoId' => $baralhoId
                        ]);
                    } else {
                        echo json_encode(['success' => false, 'message' => '⚠️ Informe o nome do baralho!']);
                    }
                } catch (Exception $e) {
                    echo json_encode(['success' => false, 'message' => 'Erro: ' . $e->getMessage()]);
                }
                exit;
        }
    }
}

// Buscar dados para exibição
$baralhos = $baralhoRepo->buscarComEstatisticas($perfilCodigo);

// Contar total de cartões para revisar
$totalParaRevisar = 0;
foreach ($baralhos as $baralho) {
    $totalParaRevisar += (int) $baralho['paraRevisar'];
}

// Buscar próximo cartão para estudar
$cartaoAtual = null;
$baralhoAtual = null;
foreach ($baralhos as $baralho) {
    $cartao = $cartaoRepo->buscarProximoParaRevisao($baralho['id']);
    if ($cartao !== null) {
        $cartaoAtual = $cartao;
        $baralhoAtual = $baralho;
        break;
    }
}

// Calcular estatísticas gerais
$totalCartoes = 0;
$taxaAcerto = 0;
$totalRevisoes = 0;

foreach ($baralhos as $baralho) {
    $stats = $cartaoRepo->buscarEstatisticas($baralho['id']);
    $totalCartoes += (int) $stats['total'];
    $totalRevisoes += (int) $stats['totalRevisoes'];
    
    if ($stats['totalRevisoes'] > 0) {
        $taxaAcerto = round(($stats['totalAcertos'] / $stats['totalRevisoes']) * 100);
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>StudyCards - Repetição Espaçada</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            color: #667eea;
            font-size: 2em;
        }

        .header .stats {
            display: flex;
            gap: 20px;
        }

        .stat-box {
            text-align: center;
            padding: 10px 20px;
            background: #f8f9fa;
            border-radius: 10px;
        }

        .stat-box .number {
            font-size: 1.8em;
            font-weight: bold;
            color: #667eea;
        }

        .stat-box .label {
            font-size: 0.9em;
            color: #666;
        }

        .nav-tabs {
            display: flex;
            gap: 15px;
            margin-bottom: 30px;
        }

        .nav-tab {
            background: white;
            padding: 15px 30px;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            font-weight: 600;
            color: #666;
            border: none;
            font-size: 1em;
        }

        .nav-tab:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.15);
        }

        .nav-tab.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .content-section {
            display: none;
        }

        .content-section.active {
            display: block;
        }

        .study-area {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            text-align: center;
        }

        .flashcard {
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            padding: 60px 40px;
            border-radius: 15px;
            margin: 30px auto;
            max-width: 600px;
            min-height: 300px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }

        .flashcard:hover {
            transform: scale(1.02);
        }

        .flashcard.flipped {
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
        }

        .card-content {
            font-size: 1.5em;
            color: #333;
            font-weight: 500;
            transition: opacity 0.2s;
        }

        .card-label {
            position: absolute;
            top: 15px;
            left: 20px;
            font-size: 0.9em;
            color: #667eea;
            font-weight: 600;
        }

        .action-buttons {
            display: flex;
            gap: 20px;
            justify-content: center;
            margin-top: 30px;
        }

        .btn {
            padding: 15px 40px;
            border: none;
            border-radius: 10px;
            font-size: 1.1em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.2);
        }

        .btn-wrong {
            background: #ff6b6b;
            color: white;
        }

        .btn-correct {
            background: #51cf66;
            color: white;
        }

        .btn-flip {
            background: #667eea;
            color: white;
            margin-bottom: 20px;
        }

        .deck-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }

        .deck-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: all 0.3s;
            cursor: pointer;
        }

        .deck-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }

        .deck-card h3 {
            color: #667eea;
            margin-bottom: 15px;
            font-size: 1.3em;
        }

        .deck-info {
            display: flex;
            justify-content: space-between;
            color: #666;
            font-size: 0.95em;
            margin-bottom: 10px;
        }

        .deck-progress {
            width: 100%;
            height: 8px;
            background: #e9ecef;
            border-radius: 10px;
            margin-top: 15px;
            overflow: hidden;
        }

        .deck-progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            border-radius: 10px;
            transition: width 0.3s;
        }

        .form-container {
            background: white;
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            max-width: 700px;
            margin: 0 auto;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: #333;
        }

        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 15px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            font-size: 1em;
            transition: border-color 0.3s;
        }

        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: #667eea;
        }

        .form-group textarea {
            min-height: 120px;
            resize: vertical;
        }

        .btn-submit {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            width: 100%;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            text-align: center;
        }

        .stat-card .icon {
            font-size: 3em;
            margin-bottom: 15px;
        }

        .stat-card .value {
            font-size: 2.5em;
            font-weight: bold;
            color: #667eea;
            margin-bottom: 10px;
        }

        .stat-card .description {
            color: #666;
            font-size: 1em;
        }

        .alert {
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-weight: 500;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .alert-info {
            background: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }

        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                gap: 20px;
                text-align: center;
            }

            .nav-tabs {
                flex-wrap: wrap;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📚 StudyCards</h1>
            <div class="stats">
                <div class="stat-box">
                    <div class="number"><?= $totalParaRevisar ?></div>
                    <div class="label">Para Revisar</div>
                </div>
                <div class="stat-box">
                    <div class="number"><?= $taxaAcerto ?>%</div>
                    <div class="label">Taxa de Acerto</div>
                </div>
            </div>
        </div>

        <div class="nav-tabs">
            <button class="nav-tab active" onclick="showSection('study')">🎯 Estudar</button>
            <button class="nav-tab" onclick="showSection('decks')">📦 Meus Baralhos</button>
            <button class="nav-tab" onclick="showSection('new')">➕ Novo Cartão</button>
            <button class="nav-tab" onclick="showSection('stats')">📊 Estatísticas</button>
        </div>

        <!-- Study Section -->
        <div id="study" class="content-section active">
            <div class="study-area">
                <h2 style="color: #667eea; margin-bottom: 20px;">Sessão de Estudos</h2>
                
                <?php if ($cartaoAtual): ?>
                    <button class="btn btn-flip" onclick="flipCard()">🔄 Virar Cartão</button>
                    
                    <div class="flashcard" id="flashcard" onclick="flipCard()">
                        <div class="card-label">PERGUNTA</div>
                        <div class="card-content">
                            <?= htmlspecialchars($cartaoAtual->pergunta) ?>
                        </div>
                    </div>

                    <div class="action-buttons">
                        <button class="btn btn-wrong" onclick="answerCard(false)">
                            ❌ Errei
                        </button>
                        <button class="btn btn-correct" onclick="answerCard(true)">
                            ✅ Acertei
                        </button>
                    </div>

                    <p style="margin-top: 30px; color: #666;">
                        Baralho: <?= htmlspecialchars($baralhoAtual['materia']) ?> • 
                        Nível: <?= $cartaoAtual->getNivelAprendizagem() ?>
                    </p>
                <?php else: ?>
                    <div class="alert alert-success">
                        🎉 Parabéns! Você revisou todos os cartões de hoje!
                    </div>
                    <p style="color: #666; margin-top: 20px;">
                        Volte amanhã para continuar seus estudos.
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Decks Section -->
        <div id="decks" class="content-section">
            <?php if (empty($baralhos)): ?>
                <div class="study-area">
                    <div class="alert alert-info">
                        📦 Você ainda não tem baralhos. Crie seu primeiro baralho para começar!
                    </div>
                </div>
            <?php else: ?>
                <div class="deck-grid">
                    <?php foreach ($baralhos as $baralho): 
                        $progresso = $baralho['totalCartoes'] > 0 
                            ? (($baralho['totalCartoes'] - $baralho['paraRevisar']) / $baralho['totalCartoes']) * 100 
                            : 0;
                    ?>
                        <div class="deck-card">
                            <h3>📘 <?= htmlspecialchars($baralho['materia']) ?></h3>
                            <?php if ($baralho['descricao']): ?>
                                <p style="color: #666; font-size: 0.9em; margin-bottom: 15px;">
                                    <?= htmlspecialchars($baralho['descricao']) ?>
                                </p>
                            <?php endif; ?>
                            <div class="deck-info">
                                <span><?= $baralho['totalCartoes'] ?> cartões</span>
                                <span><?= $baralho['paraRevisar'] ?> para revisar</span>
                            </div>
                            <div class="deck-progress">
                                <div class="deck-progress-bar" style="width: <?= round($progresso) ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- New Card Section -->
        <div id="new" class="content-section">
            <div class="form-container">
                <h2 style="color: #667eea; margin-bottom: 30px; text-align: center;">
                    Adicionar Novo Cartão
                </h2>

                <form id="formNovoCartao" onsubmit="adicionarCartao(event)">
                    <div class="form-group">
                        <label>Selecione o Baralho</label>
                        <select name="baralho_id" required>
                            <option value="">-- Escolha um baralho --</option>
                            <?php foreach ($baralhos as $baralho): ?>
                                <option value="<?= $baralho['id'] ?>">
                                    <?= htmlspecialchars($baralho['materia']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Pergunta (Frente do Cartão)</label>
                        <textarea name="pergunta" placeholder="Ex: O que é encapsulamento?" required></textarea>
                    </div>

                    <div class="form-group">
                        <label>Resposta (Verso do Cartão)</label>
                        <textarea name="resposta" placeholder="Ex: É o princípio de esconder detalhes internos..." required></textarea>
                    </div>

                    <button type="submit" class="btn btn-submit">
                        💾 Salvar Cartão
                    </button>
                </form>
            </div>
        </div>

        <!-- Statistics Section -->
        <div id="stats" class="content-section">
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="icon">🎯</div>
                    <div class="value"><?= $totalCartoes ?></div>
                    <div class="description">Total de Cartões</div>
                </div>

                <div class="stat-card">
                    <div class="icon">📝</div>
                    <div class="value"><?= $totalRevisoes ?></div>
                    <div class="description">Revisões Feitas</div>
                </div>

                <div class="stat-card">
                    <div class="icon">📚</div>
                    <div class="value"><?= count($baralhos) ?></div>
                    <div class="description">Baralhos Criados</div>
                </div>

                <div class="stat-card">
                    <div class="icon">📈</div>
                    <div class="value"><?= $taxaAcerto ?>%</div>
                    <div class="description">Taxa de Acerto</div>
                </div>
            </div>

            <div class="study-area">
                <h3 style="color: #667eea; margin-bottom: 20px;">
                    📊 Detalhes por Baralho
                </h3>
                <?php foreach ($baralhos as $baralho): 
                    $stats = $cartaoRepo->buscarEstatisticas($baralho['id']);
                ?>
                    <div style="margin-bottom: 20px; padding: 20px; background: #f8f9fa; border-radius: 10px; text-align: left;">
                        <h4 style="color: #667eea; margin-bottom: 10px;">
                            <?= htmlspecialchars($baralho['materia']) ?>
                        </h4>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px;">
                            <div>
                                <strong>Cartões:</strong> <?= $stats['total'] ?>
                            </div>
                            <div>
                                <strong>Revisões:</strong> <?= $stats['totalRevisoes'] ?>
                            </div>
                            <div>
                                <strong>Acertos:</strong> <?= $stats['totalAcertos'] ?>
                            </div>
                            <div>
                                <strong>Nível Médio:</strong> <?= $stats['nivelMedio'] ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <script>
        let isFlipped = false;
        const cardContent = {
            front: <?= json_encode($cartaoAtual ? $cartaoAtual->pergunta : '') ?>,
            back: <?= json_encode($cartaoAtual ? $cartaoAtual->resposta : '') ?>
        };
        const cartaoId = <?= $cartaoAtual ? $cartaoAtual->id : 'null' ?>;

        function showSection(sectionId) {
            document.querySelectorAll('.content-section').forEach(section => {
                section.classList.remove('active');
            });
            
            document.querySelectorAll('.nav-tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            document.getElementById(sectionId).classList.add('active');
            event.target.classList.add('active');
        }

        function flipCard() {
            const card = document.getElementById('flashcard');
            const content = card.querySelector('.card-content');
            const label = card.querySelector('.card-label');
            
            isFlipped = !isFlipped;
            content.style.opacity = '0';
            
            setTimeout(() => {
                if (isFlipped) {
                    content.textContent = cardContent.back;
                    label.textContent = "RESPOSTA";
                    card.classList.add('flipped');
                } else {
                    content.textContent = cardContent.front;
                    label.textContent = "PERGUNTA";
                    card.classList.remove('flipped');
                }
                content.style.opacity = '1';
            }, 200);
        }

        function answerCard(acertou) {
            if (!cartaoId) {
                alert('Nenhum cartão disponível!');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'responder');
            formData.append('cartao_id', cartaoId);
            formData.append('acertou', acertou);

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(data.message + '\nPróxima revisão: ' + data.proximaRevisao);
                    location.reload();
                } else {
                    alert('Erro: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Erro:', error);
                alert('Erro ao processar resposta');
            });
        }

        function adicionarCartao(event) {
            event.preventDefault();
            
            const formData = new FormData(event.target);
            formData.append('action', 'adicionar_cartao');

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                alert(data.message);
                if (data.success) {
                    event.target.reset();
                    setTimeout(() => location.reload(), 1000);
                }
            })
            .catch(error => {
                console.error('Erro:', error);
                alert('Erro ao adicionar cartão');
            });
        }
    </script>
</body>
</html>