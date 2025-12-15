<?php
/**
 * AnalisadorSintaticoDescendente.php
 * Este arquivo implementa um Parser Descendente Recursivo (LL(1) simplificado).
 *
 * Ideia geral:
 *  - O analisador léxico (AnalisadorLexico) já quebrou o texto em TOKENS.
 *  - O parser consome esses tokens em ordem e valida se eles seguem a gramática.
 *  - Cada NÃO-TERMINAL da gramática vira um método (programa(), comandos(), etc.).
 *
 * Características:
 *  - Lookahead de 1 token: sempre existe um "tokenAtual" em mãos.
 *  - Tratamento básico de erro: quando encontra algo inesperado, registra erro
 *    e tenta avançar (consome 1 token) para não travar em loop infinito.
 */

require_once("analisadorLexico.php"); // O parser depende do léxico para obter tokens

class AnalisadorSintaticoDescendente {

    /** @var AnalisadorLexico referência ao analisador léxico já executado */
    private $lexico;

    /** @var Token|null token atual (lookahead), usado para decidir derivação */
    private $tokenAtual;

    /** @var string[] lista de erros sintáticos encontrados */
    private $erros = [];

    /**
     * Construtor: recebe o léxico e posiciona o parser no primeiro token.
     * - reset() garante que nextToken() comece do início da lista.
     * - tokenAtual inicia com o primeiro token disponível.
     */
    public function __construct(AnalisadorLexico $lexico) {
        $this->lexico = $lexico;
        $this->lexico->reset();              // volta o ponteiro do léxico para o início
        $this->tokenAtual = $this->lexico->nextToken(); // pega o primeiro token (lookahead)
    }

    /**
     * Método principal: inicia a análise a partir do símbolo inicial (programa).
     * Retorna true se não houve erros, false caso contrário.
     */
    public function analisar() {
        $this->erros = [];

        // Símbolo inicial da gramática
        $this->programa();

        // Se sobrou token após derivar tudo, então há "lixo" no final do código.
        if ($this->tokenAtual !== null) {
            $this->adicionarErro("Tokens extras além do esperado: " . $this->tokenAtual);
        }

        return empty($this->erros);
    }

    /**
     * Consome o token atual se ele for do tipo esperado.
     * Se não for, registra erro e tenta seguir consumindo 1 token para recuperar.
     *
     * Esse método é o coração de um parser LL:
     * - ele “confere” a entrada e avança o lookahead.
     */
    private function consumir($tipo) {

        // Caso especial: acabou a entrada antes do esperado
        if ($this->tokenAtual === null) {
            $this->adicionarErro("Fim inesperado da entrada, esperado: $tipo");
            return;
        }

        // Se o token atual é do tipo esperado, avança normalmente
        if ($this->tokenAtual->getTipo() === $tipo) {
            $this->tokenAtual = $this->lexico->nextToken();
        } else {
            // Erro: token diferente do esperado
            $this->adicionarErro("Esperado token $tipo, encontrado " . $this->tokenAtual->getTipo());

            // Recuperação simples:
            // consome 1 token para tentar voltar a sincronizar a análise
            $this->tokenAtual = $this->lexico->nextToken();
        }
    }

    /** Registra uma mensagem de erro na lista */
    private function adicionarErro($msg) {
        $this->erros[] = $msg;
    }

    // Regras da gramática (não-terminais)

    /**
     * programa -> declaracoes comandos
     * Símbolo inicial (ponto de entrada do parser).
     */
    private function programa() {
        $this->declaracoes();
        $this->comandos();
    }

    /**
     * declaracoes -> var ID ; declaracoes | ε
     * Ou seja: zero ou mais declarações.
     *
     * Observação:
     * - Aqui está assumido que declaração começa com token "VAR"
     *   (poderia ser int/char/bool em outra linguagem).
     */
    private function declaracoes() {
        // Se o lookahead indica uma declaração (VAR), consome e chama novamente (recursão)
        if ($this->tokenAtual !== null && $this->tokenAtual->getTipo() === "VAR") {
            $this->consumir("VAR");
            $this->consumir("ID");
            $this->consumir("PV");
            $this->declaracoes(); // continua tentando reconhecer mais declarações
        }
        // Caso contrário, é ε (vazio): não faz nada e retorna
    }

    /**
     * comandos -> comando comandos | ε
     * Implementado como loop (zero ou mais comandos).
     *
     * O conjunto in_array(...) define quais tokens podem iniciar um comando.
     */
    private function comandos() {
        while (
            $this->tokenAtual !== null &&
            in_array($this->tokenAtual->getTipo(), ["ID","IF","WHILE","FOR","READ","PRINT","INIBLOCO"])
        ) {
            $this->comando();
        }
        // Se não for início de comando, considera ε e retorna
    }

    /**
     * comando -> atribuicao | condicional | laco | entrada | saida | bloco
     * Decide qual produção usar com base no lookahead (tokenAtual).
     */
    private function comando() {
        if ($this->tokenAtual === null) {
            $this->adicionarErro("Fim inesperado na análise de comando");
            return;
        }

        switch ($this->tokenAtual->getTipo()) {
            case "ID":
                $this->atribuicao();
                break;

            case "IF":
                $this->condicional();
                break;

            case "WHILE":
            case "FOR":
                $this->laco();
                break;

            case "READ":
                $this->entrada();
                break;

            case "PRINT":
                $this->saida();
                break;

            case "INIBLOCO":
                $this->bloco();
                break;

            default:
                // Se chegou aqui, não é um comando válido (erro + avanço)
                $this->adicionarErro("Token inesperado em comando: " . $this->tokenAtual->getTipo());
                $this->tokenAtual = $this->lexico->nextToken();
                break;
        }
    }

    /**
     * atribuicao -> ID ATRIBUICAO expressao PV
     * Ex.: x = 10 + 2;
     */
    private function atribuicao() {
        $this->consumir("ID");
        $this->consumir("ATRIBUICAO");
        $this->expressao();
        $this->consumir("PV");
    }

    /**
     * condicional -> IF ( expressao ) comando [ELSE comando]
     * Observação:
     * - Aqui o corpo do IF é "comando", então pode ser bloco ou comando simples.
     */
    private function condicional() {
        $this->consumir("IF");
        $this->consumir("AP");     // '('
        $this->expressao();
        $this->consumir("FP");     // ')'
        $this->comando();

        // ELSE é opcional
        if ($this->tokenAtual !== null && $this->tokenAtual->getTipo() === "ELSE") {
            $this->consumir("ELSE");
            $this->comando();
        }
    }

    /**
     * laco -> WHILE ( expressao ) comando
     *      | FOR ( atribuicao expressao ; atribuicao ) comando
     *
     * Atenção:
     * - A forma do FOR aqui depende de como seu léxico/tokens estão definidos.
     * - A chamada atribuicao() consome PV no final, então precisa cuidado na gramática.
     */
    private function laco() {
        if ($this->tokenAtual->getTipo() === "WHILE") {
            $this->consumir("WHILE");
            $this->consumir("AP");
            $this->expressao();
            $this->consumir("FP");
            $this->comando();

        } elseif ($this->tokenAtual->getTipo() === "FOR") {
            $this->consumir("FOR");
            $this->consumir("AP");

            // Parte 1 do for: atribuicao
            $this->atribuicao();

            // Parte 2 do for: expressao (condição)
            $this->expressao();
            $this->consumir("PV");

            // Parte 3 do for: atribuicao (incremento)
            $this->atribuicao();

            $this->consumir("FP");
            $this->comando();
        }
    }

    /**
     * entrada -> READ ( ID ) ;
     */
    private function entrada() {
        $this->consumir("READ");
        $this->consumir("AP");
        $this->consumir("ID");
        $this->consumir("FP");
        $this->consumir("PV");
    }

    /**
     * saida -> PRINT ( expressao ) ;
     */
    private function saida() {
        $this->consumir("PRINT");
        $this->consumir("AP");
        $this->expressao();
        $this->consumir("FP");
        $this->consumir("PV");
    }

    /**
     * bloco -> { comandos }
     */
    private function bloco() {
        $this->consumir("INIBLOCO");  // '{'
        $this->comandos();
        $this->consumir("FIMBLOCO");  // '}'
    }

    /**
     * expressao -> termo ( (SOMA|SUBTRACAO) termo )*
     * Implementa precedência: soma/sub são mais fracos que mult/div.
     */
    private function expressao() {
        $this->termo();

        // Enquanto houver + ou -, continua consumindo e lendo termos
        while (
            $this->tokenAtual !== null &&
            in_array($this->tokenAtual->getTipo(), ["SOMA", "SUBTRACAO"])
        ) {
            $this->consumir($this->tokenAtual->getTipo()); // consome SOMA ou SUBTRACAO
            $this->termo();
        }
    }

    /**
     * termo -> fator ( (MULTIPLICACAO|DIVISAO) fator )*
     * Implementa precedência: mult/div são mais fortes que soma/sub.
     */
    private function termo() {
        $this->fator();

        // Enquanto houver * ou /, continua consumindo e lendo fatores
        while (
            $this->tokenAtual !== null &&
            in_array($this->tokenAtual->getTipo(), ["MULTIPLICACAO", "DIVISAO"])
        ) {
            $this->consumir($this->tokenAtual->getTipo()); // consome MULTIPLICACAO ou DIVISAO
            $this->fator();
        }
    }

    /**
     * fator -> ID | CONST | ( expressao )
     * Unidade mais básica de uma expressão.
     */
    private function fator() {
        if ($this->tokenAtual === null) {
            $this->adicionarErro("Fim inesperado durante análise de fator");
            return;
        }

        switch ($this->tokenAtual->getTipo()) {
            case "ID":
                $this->consumir("ID");
                break;

            case "CONST":
                $this->consumir("CONST");
                break;

            case "AP":
                $this->consumir("AP");
                $this->expressao();
                $this->consumir("FP");
                break;

            default:
                // erro + avanço para evitar loop
                $this->adicionarErro("Token inesperado em fator: " . $this->tokenAtual->getTipo());
                $this->tokenAtual = $this->lexico->nextToken();
                break;
        }
    }

    public function getErros() {
        return $this->erros;
    }
}
?>
