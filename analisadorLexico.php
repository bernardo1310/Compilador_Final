<?php
/**
 * AnalisadorLexico (Scanner)
 * Responsabilidade:
 *  - Percorrer o código-fonte caractere a caractere
 *  - Simular um AFD (Autômato Finito Determinístico) usando:
 *      - tabela de transições: Lexico::getTransicoes()
 *      - estados finais:       Lexico::getFinais()
 *  - Produzir uma lista de Tokens (tipo, lexema, posição, linha, coluna)
 *  - Registrar erros léxicos quando o caractere não pertence a nenhuma transição
 *
 * Observações importantes:
 *  - Estados finais podem produzir tokens ou ignorar (ex.: WS = whitespace)
 *  - O analisador NÃO “pula” o caractere atual quando fecha um token:
 *      ele reseta estado/lexema e reprocessa o mesmo char na próxima iteração.
 */

require_once("token.php");  // classe Token (tipo, lexema, pos, linha, col)
require_once("lexico.php"); // tabela do AFD: transições e estados finais

class AnalisadorLexico {

    /** @var Token[] lista de tokens reconhecidos */
    private array $tokens = [];

    /** @var string[] lista de mensagens de erro léxico */
    private array $erros = [];

    /** @var string código-fonte completo */
    private string $entrada = "";

    /** @var int posição absoluta (índice) dentro da string de entrada */
    private int $pos = 0;

    /**
     * @var int índice do "ponteiro" de leitura para nextToken/prevToken
     * Começa em -1 para que o primeiro nextToken() retorne tokens[0].
     */
    private int $ultimoTokenIndex = -1;

    /**
     * Executa a análise léxica em cima de uma string de entrada.
     * Ao final, preenche $this->tokens e $this->erros.
     */
    public function analisar($entrada): void {

        // Reinicia tudo para não "misturar" tokens/erros de execuções anteriores
        $this->tokens = [];
        $this->erros = [];
        $this->entrada = (string)$entrada;
        $this->pos = 0;

        // IMPORTANTÍSSIMO:
        // se não resetar, nextToken() pode começar no meio do array de tokens antigo.
        $this->ultimoTokenIndex = -1;

        // Estado inicial do AFD
        $estado = "q0";

        // Lexema sendo construído (sequência de caracteres do token atual)
        $lexema = "";

        // Posição absoluta onde o token começou (para debug/relatório)
        $posTokenInicio = 0;

        // Controle de linha/coluna (para mensagens de erro e metadados do token)
        $linha = 1;
        $col = 1;

        // Linha/coluna de início do token atual
        $linhaIniToken = 1;
        $colIniToken = 1;

        // Carrega tabela do AFD
        $transicoes = Lexico::getTransicoes(); // ex: $transicoes['q0']['i'] = 'q_int_1'
        $finais = Lexico::getFinais();         // ex: $finais['qINT'] = 'INT'

        $len = strlen($this->entrada);

        /**
         * Loop principal:
         * - tenta consumir caractere por caractere, mudando de estado via transição
         * - quando não tem transição, verifica se o estado atual é final
         *     - se final: fecha token e reseta para reprocessar o mesmo char
         *     - se não final: erro léxico, consome o char inválido e reseta
         */
        while ($this->pos < $len) {
            $char = $this->entrada[$this->pos];

            // 1) Existe transição definida para (estado atual, char atual)?
            if (isset($transicoes[$estado][$char])) {

                // Se o lexema está vazio, significa que estamos começando um token novo:
                // aqui marcamos o início dele (pos, linha, col)
                if ($lexema === "") {
                    $posTokenInicio = $this->pos;
                    $linhaIniToken  = $linha;
                    $colIniToken    = $col;
                }

                // Avança no AFD para o próximo estado
                $estado = $transicoes[$estado][$char];

                // Adiciona char ao lexema atual
                $lexema .= $char;

                // Avança o cursor na entrada e atualiza linha/coluna
                $this->pos++;
                if ($char === "\n") {
                    $linha++;
                    $col = 1;
                } else {
                    $col++;
                }
            }

            // 2) Não há transição, MAS o estado atual é final => token terminou aqui.
            elseif (isset($finais[$estado])) {

                // Se não é whitespace (WS), cria token
                // WS é ignorado para não poluir a lista com espaços e quebras de linha.
                if ($finais[$estado] !== "WS" && $lexema !== "") {
                    $this->tokens[] = new Token(
                        $finais[$estado], // tipo
                        $lexema,          // lexema
                        $posTokenInicio,  // posição absoluta inicial
                        $linhaIniToken,   // linha inicial
                        $colIniToken      // coluna inicial
                    );
                }

                /**
                 * Reseta para reconhecer o próximo token.
                 * Repare que NÃO consumimos o caractere atual aqui.
                 * Isso é intencional:
                 * - O char que "quebrou" a transição pode ser o início do próximo token
                 *   (ex.: após "int", o próximo char pode ser espaço ou identificador).
                 */
                $lexema = "";
                $estado = "q0";
            }

            // 3) Não há transição e não é estado final => erro léxico
            else {
                $this->erros[] =
                    "Erro léxico: caractere inválido '" . $char . "' próximo de '" . $lexema .
                    "' na posição " . $this->pos . " (linha {$linha}, col {$col})";

                // Reseta máquina e consome o caractere inválido (para não loopar)
                $lexema = "";
                $estado = "q0";
                $this->pos++;

                // Atualiza linha/col mesmo no caso de erro
                if ($char === "\n") {
                    $linha++;
                    $col = 1;
                } else {
                    $col++;
                }
            }
        }

        /**
         * Após terminar o loop (EOF):
         * - pode existir um token pendente sendo construído (lexema != "")
         * - se o estado atual é final, fecha token
         * - se não é final, reporta token incompleto
         */
        if (isset($finais[$estado]) && $finais[$estado] !== "WS" && $lexema !== "") {
            $this->tokens[] = new Token(
                $finais[$estado],
                $lexema,
                $posTokenInicio,
                $linhaIniToken,
                $colIniToken
            );
        } elseif ($lexema !== "" && !isset($finais[$estado])) {
            $this->erros[] =
                "Erro léxico: token incompleto '" . $lexema . "' na posição " . $posTokenInicio .
                " (linha {$linhaIniToken}, col {$colIniToken})";
        }
    }

    // Getters

    public function getTokens() { return $this->tokens; }
    public function getErros()  { return $this->erros; }

    // Navegação nos tokens (útil para parser/depuração)

    /**
     * Retorna o próximo token (incrementa o índice interno).
     * Retorna null se não houver mais tokens.
     */
    public function nextToken() {
        $this->ultimoTokenIndex++;
        if ($this->ultimoTokenIndex < count($this->tokens)) {
            return $this->tokens[$this->ultimoTokenIndex];
        }
        return null;
    }

    /**
     * Volta um token (decrementa o índice interno).
     * Retorna null se já estiver no início.
     */
    public function prevToken() {
        if ($this->ultimoTokenIndex > 0) {
            $this->ultimoTokenIndex--;
            return $this->tokens[$this->ultimoTokenIndex];
        }
        return null;
    }

    /**
     * Reinicia o "ponteiro" de leitura para que o próximo nextToken()
     * volte a retornar o primeiro token do array.
     */
    public function reset(): void {
        $this->ultimoTokenIndex = -1;
    }

    /**
     * Permite imprimir o analisador (debug):
     * echo $lexico; => lista de tokens linha a linha
     */
    public function __toString(): string {
        $out = "";
        foreach ($this->tokens as $t) $out .= $t . "\n";
        return $out;
    }
}
?>
