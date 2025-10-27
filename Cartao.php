<?php

declare(strict_types=1);

// Importa a classe pai, da qual vamos herdar.
require_once 'MaterialEstudo.php';

/**
 * Representa um "flashcard" com frente (pergunta) e verso (resposta).
 * É uma implementação concreta da classe abstrata MaterialEstudo.
 */
class Cartao extends MaterialEstudo
{
    /**
     * O construtor do Cartao.
     *
     * @param string $pergunta O conteúdo da frente do cartão.
     * @param string $resposta O conteúdo do verso do cartão.
     */
    public function __construct(
        public string $pergunta,
        public readonly string $resposta
    ) {
        // Chama o construtor da classe PAI (MaterialEstudo) para
        // inicializar as propriedades herdadas ($pergunta, $nivelAprendizagem, etc.).
        parent::__construct($pergunta);
    }

    /**
     * Processa a resposta do usuário para este cartão.
     * Este método implementa o método abstrato da classe pai.
     *
     * @param bool $acertou TRUE se o usuário acertou, FALSE caso contrário.
     * @param AlgoritmoSRS $algoritmo O objeto que fará o cálculo.
     * @return void
     */
    public function responder(bool $acertou, AlgoritmoSRS $algoritmo): void
    {
        // 1. Delega o cálculo pesado para o algoritmo.
        $resultado = $algoritmo->calcular($this->nivelAprendizagem, $acertou);

        // 2. Atualiza suas próprias propriedades com o resultado do cálculo.
        $this->nivelAprendizagem = $resultado['novoNivel'];
        $this->dataProximaRevisao = $resultado['novaData'];

        echo "<p>Cartão respondido! Novo nível: {$this->nivelAprendizagem}. Próxima revisão em: {$this->dataProximaRevisao->format('d/m/Y')}.</p>";
    }
}